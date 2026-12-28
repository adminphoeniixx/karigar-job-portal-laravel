"""
The voice on the screening call.

Laravel decides *who* to ring and *what to say*; this service holds the actual
conversation and reports back. It never touches the database — everything it
needs arrives as job metadata from App\\Services\\Screening\\LiveKitVoiceAgent,
and everything it learns goes back through one signed webhook.

Flow for a single call:

    dispatch (metadata) -> dial the worker -> wait for them to answer
      -> talk -> extract a structured result -> POST it to Laravel

Kept deliberately thin. Retries, calling hours, who may be called and what
happens to the answer all live in Laravel, so this file has no policy in it.
"""

from __future__ import annotations

import asyncio
import contextlib
import json
import logging
from logging.handlers import RotatingFileHandler
import os
import re
import time
import unicodedata
from datetime import datetime
from pathlib import Path
from typing import Any, Callable
from zoneinfo import ZoneInfo

import aiohttp
import av
from dotenv import load_dotenv
from livekit import api
from livekit.agents import (
    Agent,
    AgentSession,
    APIConnectOptions,
    APIStatusError,  # noqa: F401 - what a refusing vendor raises; the tests use it
    JobContext,
    WorkerOptions,
    cli,
    function_tool,
    inference,
)
from livekit.agents import llm as llm_module, stt as stt_module, tts as tts_module

# Imported here, at module level, and not inside the builders where they are
# actually used: LiveKit registers a plugin the moment it is imported, and it
# refuses a registration that does not come from the main thread. Importing
# lazily puts it on the job task instead, and the call dies before the first
# word with "Plugins must be registered on the main thread".
#
# Absent on a LiveKit Cloud deployment, which needs no vendor plugins at all —
# hence the guard rather than a plain import.
try:
    from livekit.plugins import cartesia, deepgram, elevenlabs, inworld, openai
except ImportError:  # pragma: no cover - depends on how the image was built
    cartesia = deepgram = elevenlabs = inworld = openai = None  # type: ignore[assignment]

load_dotenv()

logger = logging.getLogger("screening-agent")

# A copy of the log on disk, readable from the easypanel console with `tail`.
# The panel's own log view went blank on 2026-11-16, right when a call needed
# debugging, and docker's log stream is not reachable from inside the
# container. Module level, so the job processes (forked from a preloaded
# forkserver) inherit it along with the main one. Best effort: a read-only
# filesystem just means no file.
_LOG_FILE = os.getenv("SCREENING_LOG_FILE", "/app/logs/agent.log")


class _DefaultCallId(logging.Filter):
    def filter(self, record: logging.LogRecord) -> bool:
        if not hasattr(record, "call_id"):
            record.call_id = "-"

        return True


try:
    os.makedirs(os.path.dirname(_LOG_FILE), exist_ok=True)
    _file_log = RotatingFileHandler(_LOG_FILE, maxBytes=5_000_000, backupCount=2, encoding="utf-8")
    _file_log.setLevel(logging.INFO)
    _file_log.addFilter(_DefaultCallId())
    _file_log.setFormatter(logging.Formatter("%(asctime)s %(levelname)s %(name)s [%(call_id)s] %(message)s"))

    for _name in ("screening-agent", "livekit", "livekit.agents", "livekit.plugins"):
        logging.getLogger(_name).addHandler(_file_log)
except OSError:
    pass

# How long to wait for someone to pick up. Beyond this the carrier has almost
# always given up too, and Laravel will schedule the retry.
ANSWER_TIMEOUT = float(os.getenv("SCREENING_ANSWER_TIMEOUT", "45"))

# The backstop on a call that will not end by itself. The agent hangs up when it
# is done, but that depends on the model calling the tool — a worker who never
# speaks, or a model that keeps finding one more thing to say, would otherwise
# hold the line open and bill STT, TTS and the LLM for it.
#
# The call is a short interview now — who is this, still interested, six
# questions, goodbye — which runs about three minutes at a natural speaking
# pace. The cap sits well above that so a slow talker is not cut off
# mid-answer; anything still going at five minutes has gone wrong.
MAX_CALL_SECONDS = float(os.getenv("SCREENING_MAX_CALL_SECONDS", "300"))

# How fast the voice speaks, as Sarvam's multiplier. At its default of 1.0,
# bulbul:v3 read the Hindi script at 210-230 words a minute, and on a phone
# line that sounds like every sentence said in one breath. 0.8 measured
# 155-175, the pace of a person talking, with about half a second of breath
# at each full stop. Only the Sarvam voice takes it.
TTS_PACE = float(os.getenv("SCREENING_TTS_PACE", "0.8"))

WEBHOOK_URL = os.environ["SCREENING_WEBHOOK_URL"]
WEBHOOK_SECRET = os.environ["SCREENING_WEBHOOK_SECRET"]
# Where the call's audio goes, next to the result webhook unless set.
RECORDING_URL = os.getenv("SCREENING_RECORDING_URL") or WEBHOOK_URL.rstrip("/") + "/recording"

# Models. Plain "provider/model" strings run on LiveKit Inference — no separate
# accounts or keys. Swap TTS to a Sarvam plugin here if the Indic voices win the
# listening test; nothing else in this file changes.
STT_MODEL = os.getenv("SCREENING_STT", "deepgram/nova-3")
TTS_MODEL = os.getenv("SCREENING_TTS", "cartesia/sonic-3")
LLM_MODEL = os.getenv("SCREENING_LLM", "openai/gpt-4o-mini")

# Where speech and the LLM come from:
#
#   "inference" — LiveKit's gateway. One account, no vendor keys. Only works on
#                 LiveKit Cloud: the gateway checks that the room belongs to the
#                 project and answers a self-hosted job with 401.
#   "plugins"   — each vendor called directly with our own key. This is what a
#                 self-hosted deployment must use.
#
# The model strings are the same either way ("provider/model"), so switching
# hosting does not mean rewriting the config.
SPEECH_BACKEND = os.getenv("SCREENING_SPEECH", "inference")

# Optional LiveKit Cloud project credentials, when they differ from the media
# server's (only meaningful on the "inference" backend).
INFERENCE_KEY = os.getenv("LIVEKIT_INFERENCE_API_KEY")
INFERENCE_SECRET = os.getenv("LIVEKIT_INFERENCE_API_SECRET")

INFERENCE_AUTH: dict[str, str] = (
    {"api_key": INFERENCE_KEY, "api_secret": INFERENCE_SECRET}
    if INFERENCE_KEY and INFERENCE_SECRET
    else {}
)

# An OpenAI-compatible endpoint for the LLM. The rest of the platform already
# runs its AI on DigitalOcean's Llama, and that same account works here — one
# less vendor to sign up with when self-hosting.
LLM_BASE_URL = os.getenv("SCREENING_LLM_BASE_URL")
LLM_API_KEY = os.getenv("SCREENING_LLM_API_KEY")

# What to tell the STT it is listening to. Hindi calls are never pure Hindi —
# "kal subah 10 baje site pe aa jaunga" is one sentence in two languages — so
# they go to the multilingual model rather than to `hi`, which drops the English
# words. Everything else passes its own code straight through.
STT_LANGUAGES = {"hi": "multi", "en": "multi"}

# The clock the worker is speaking against, and the one Laravel parses the
# extracted slot in. Both ends must agree or the interview lands hours out.
SCREENING_TIMEZONE = os.getenv("SCREENING_TIMEZONE", "Asia/Kolkata")

def load_metadata(ctx: JobContext) -> dict[str, Any]:
    """
    The script for this call. Normally it arrives as job metadata from Laravel.

    In rehearsal it comes from a file instead (`php artisan screening:rehearse`
    writes it), which is what makes it possible to test the script, the voice
    and the extraction with no carrier and no phone line — the one part of this
    feature that cannot be bought on a free trial.
    """
    raw = ctx.job.metadata if ctx.job else None

    if raw:
        return json.loads(raw)

    path = os.getenv("SCREENING_TEST_SCRIPT")

    if not path:
        raise RuntimeError(
            "No job metadata and no SCREENING_TEST_SCRIPT set. "
            "Run `php artisan screening:rehearse <application-id>` first."
        )

    with open(path, encoding="utf-8") as handle:
        return json.load(handle)


def split_model(spec: str) -> tuple[str, str]:
    """"deepgram/nova-3" -> ("deepgram", "nova-3"). No slash means no vendor."""
    provider, _, model = spec.partition("/")

    return provider, model or provider


def build_stt(meta: dict[str, Any]) -> stt_module.STT:
    """
    Speech recognition, told which language it is listening to.

    This is not optional decoration. Left at its default the model listens for
    English, and a worker saying "haan sir, parso subah gyarah baje aa jaunga"
    comes back as nonsense — which then poisons the LLM's reply and the
    extraction after it. Deepgram's multilingual code handles the code-switching
    a karigar actually does (Hindi sentence, English words for time and money).
    """
    language = meta.get("language", "hi")

    if SPEECH_BACKEND == "inference":
        return inference.STT(
            model=STT_MODEL,
            language=STT_LANGUAGES.get(language, language),
            **INFERENCE_AUTH,
        )

    provider, model = split_model(STT_MODEL)

    if provider == "deepgram" and deepgram is not None:
        return deepgram.STT(model=model, language=STT_LANGUAGES.get(language, language))

    if provider == "inworld" and inworld is not None:
        # Same account as the TTS, which is the point: one vendor, one key, and
        # a free tier that covers both. Wants BCP-47, like its TTS does.
        # STT_MODEL whole, not the split id — the odd one out on purpose.
        # Inworld's STT takes a routed name whose first segment is the vendor
        # ("inworld/inworld-stt-1", "assemblyai/...", "soniox/..."), so the
        # prefix this file strips everywhere else is part of the id here. Its
        # TTS, one branch down, does want the bare name. Send "inworld-stt-1"
        # and the socket opens, then closes on the first audio chunk.
        return inworld.STT(
            model=STT_MODEL,
            language=f"{language}-IN" if len(language) == 2 else language,
        )

    raise RuntimeError(f"No self-hosted STT plugin available for '{provider}'.")


def build_tts(meta: dict[str, Any]) -> tts_module.TTS:
    """
    The voice, told which language to speak.

    Same trap in reverse: the default voice reads Hindi words with English
    pronunciation, which is the fastest way to get hung up on. The voice id is
    provider-specific — Sarvam calls it a speaker, ElevenLabs a voice_id — so it
    is only passed when one is actually configured, and never across vendors: a
    name from the wrong provider synthesises silence rather than erroring.

    Language is passed provider-shaped too: Sarvam wants `hi-IN` in its own
    field, Cartesia a bare `hi`, Inworld a BCP-47 tag.
    """
    language = meta.get("language", "hi")
    # The voice Laravel asks for (config screening.voice, a Sarvam speaker name
    # like "shreya"), unless the agent pins its own: the vendor's voice ids are
    # not interchangeable ("Shreya" on Inworld, "shreya" on Sarvam), and the
    # agent's env is the one place that knows which vendor is on. Set
    # SCREENING_TTS_VOICE next to SCREENING_TTS.
    voice = os.getenv("SCREENING_TTS_VOICE", "").strip() or str(meta.get("voice") or "").strip()

    if SPEECH_BACKEND == "inference":
        return inference.TTS(
            model=TTS_MODEL,
            language=language,
            **({"voice": voice} if voice else {}),
            **INFERENCE_AUTH,
        )

    provider, model = split_model(TTS_MODEL)

    if provider == "cartesia" and cartesia is not None:
        return cartesia.TTS(model=model, language=language, **({"voice": voice} if voice else {}))

    if provider == "elevenlabs" and elevenlabs is not None:
        return elevenlabs.TTS(model=model, language=language, **({"voice_id": voice} if voice else {}))

    if provider == "inworld" and inworld is not None:
        # The only vendor whose free tier will clone a voice, so this is the
        # branch a cloned `SCREENING_VOICE` runs through. Cloned ids are
        # workspace-scoped and look like "silver-frog-2311__karigar-hindi";
        # built-in ones are bare names like "Meher".
        return inworld.TTS(
            model=model,
            language=f"{language}-IN" if len(language) == 2 else language,
            **({"voice": voice} if voice else {}),
        )

    raise RuntimeError(f"No self-hosted TTS plugin available for '{provider}'.")


def build_llm() -> llm_module.LLM:
    """
    The brain. On LiveKit Cloud this is the inference gateway; self-hosted it is
    any OpenAI-compatible endpoint — including the DigitalOcean Llama the rest
    of the platform's AI already runs on, which is why no new LLM account is
    needed to leave the cloud.
    """
    if SPEECH_BACKEND == "inference":
        return inference.LLM(model=LLM_MODEL, **INFERENCE_AUTH)

    if openai is None:
        raise RuntimeError("The openai plugin is required for a self-hosted LLM.")

    _, model = split_model(LLM_MODEL)

    return openai.LLM(
        model=model,
        **({"base_url": LLM_BASE_URL} if LLM_BASE_URL else {}),
        **({"api_key": LLM_API_KEY} if LLM_API_KEY else {}),
    )


async def voice_problem(meta: dict[str, Any]) -> str | None:
    """
    Why the AI could not speak on this call, or None when it can.

    Tried before dialling. On 2026-12-28 the voice vendor's credit ran out and
    the calls went on: people picked up to silence. Asked for as one short clip,
    not over the call's streaming socket, because that one hides the vendor's
    status (a 402 comes back as "Connection error"). Two tries, so that one
    dropped request does not hold the calls up.
    """
    problem = ""

    for _ in range(2):
        try:
            voice = build_tts(meta)

            try:
                clip = voice.synthesize("जी", conn_options=APIConnectOptions(max_retry=0, timeout=8))
                frame = await asyncio.wait_for(clip.collect(), timeout=10)
            finally:
                await voice.aclose()

            if frame.duration > 0:
                return None

            problem = "no sound came back"
        except Exception as e:  # noqa: BLE001 - whatever it is, there is no voice
            status = getattr(e, "status_code", None)
            words = getattr(e, "message", "") or str(e) or type(e).__name__
            problem = f"{status} {words}" if status and status > 0 else words

    return problem[:180]


async def entrypoint(ctx: JobContext) -> None:
    meta: dict[str, Any] = load_metadata(ctx)
    # No dial block means nobody is being rung: we are in console mode or an
    # inbound call, and whoever is in the room is who we talk to.
    dial = meta.get("dial")
    call_id = meta.get("room")

    await ctx.connect()

    if dial is None:
        logger.info("rehearsal mode — no phone line, talking to whoever is here")
        await converse(ctx, meta, call_id)
        return

    # No voice, no call. Laravel books it again and holds the others.
    if problem := await voice_problem(meta):
        logger.error("no voice, not dialling: %s", problem, extra={"call_id": call_id})
        await report(call_id, status="failed", failure_reason=f"voice_down: {problem}")
        ctx.shutdown()
        return

    # Dial from here rather than from Laravel so the agent is already in the
    # room when the worker answers. Dialling first would let them pick up to
    # silence, and a karigar hangs up on silence within two seconds.
    try:
        await ctx.api.sip.create_sip_participant(
            api.CreateSIPParticipantRequest(
                room_name=meta["room"],
                sip_trunk_id=dial["sip_trunk_id"],
                sip_call_to=dial["sip_call_to"],
                participant_identity=dial["participant_identity"],
                participant_name=dial["participant_name"],
                krisp_enabled=dial.get("krisp_enabled", True),
                wait_until_answered=dial.get("wait_until_answered", True),
                play_dialtone=dial.get("play_dialtone", False),
            )
        )
    except api.TwirpError as e:
        # SIP status tells us *why*: busy, rejected, unallocated number. Laravel
        # decides whether that earns a retry.
        await report(
            call_id,
            status="failed",
            failure_reason=e.metadata.get("sip_status", e.message) if e.metadata else e.message,
        )
        ctx.shutdown()
        return

    try:
        participant = await asyncio.wait_for(
            ctx.wait_for_participant(identity=dial["participant_identity"]),
            timeout=ANSWER_TIMEOUT,
        )
    except asyncio.TimeoutError:
        await report(call_id, status="no_answer", failure_reason="answer_timeout")
        ctx.shutdown()
        return

    logger.info("worker answered", extra={"call_id": call_id, "participant": participant.identity})
    # Tell Laravel they picked up, so the apps show "On call" rather than
    # "Dialing" for the whole call. Fire and forget: a slow webhook must not
    # hold the greeting back.
    asyncio.create_task(report(call_id, status="in_progress"))

    await converse(ctx, meta, call_id)


# The hang-up, written out as text instead of called. llama-4-maverick does
# this often enough to matter: rather than a tool call it ends its goodbye with
# "[end_call()]" in the reply itself. That text went straight to the voice —
# the worker heard "end underscore call" — and since no tool ran, nothing hung
# up either. Brackets, parentheses and case all vary, so the pattern is loose.
END_CALL_TEXT = re.compile(r"\[?\s*end_call\s*(\(\s*\))?\s*\]?", re.IGNORECASE)


def _held_back(buffer: str) -> int:
    """
    How many trailing characters might be the start of an END_CALL_TEXT the
    next chunk completes. The model streams "[", "end", "_call", "()]" as
    separate chunks, so a chunk cannot be passed on until it is clear it is not
    the front half of one.
    """
    bracket = buffer.rfind("[")

    if bracket != -1 and "]" not in buffer[bracket:]:
        return len(buffer) - bracket

    lowered = buffer.lower()

    for size in range(min(len(buffer), len("end_call")), 0, -1):
        if "end_call".startswith(lowered[-size:]):
            return size

    return 0


# What an answering machine says and a person on the phone does not. The Hindi
# speech model writes an English greeting in Devanagari ("ट्रू कॉलर वॉइसमेल.
# प्लीज़ लीव योर म…", call #94, 2026-12-28), so both scripts are here. Whole
# phrases, never single words like "message" or "record": hanging up on a
# karigar is far worse than two minutes spent on a machine.
VOICEMAIL = re.compile(
    unicodedata.normalize("NFC", r"voice\s?-?mail|answering machine|\bmail\s?box\b"
    r"|(?:after|at) the (?:tone|beep)"
    r"|(?:leave|record) (?:me |us )?(?:a|your|the) (?:\w+ )?(?:message|voice)"
    r"|person you(?:'re| are| have)? (?:are )?(?:trying|called|calling)"
    r"|call has been forwarded"
    r"|(?:वॉ|वा|वो|व्वा)(?:इस|यस|इज़|यज)\s?-?मे(?:ल|इल)|मेल\s?बॉक्स"
    r"|(?:आफ्टर|एट|ऐट) (?:द|दी) (?:टोन|बीप)"
    r"|(?:लीव|रिकॉर्ड) (?:अ|ए|योर|यौर|युअर) (?:मै|मे|वॉ)"
    r"|(?:टोन|बीप) के बाद"
    r"|(?:संदेश|सन्देश|मैसेज) (?:छोड़ें|छोड़िए|छोड़िये|रिकॉर्ड करें|रिकॉर्ड कीजिए)"
    r"|आप जिस (?:व्यक्ति|नंबर|ग्राहक|उपभोक्ता|सब्सक्राइबर).*(?:उपलब्ध नहीं|संपर्क|स्विच|नेटवर्क|पहुँच|पहुंच)"),
    re.IGNORECASE,
)

# A machine speaks first. Past this, the word is a person's own.
VOICEMAIL_WINDOW = 60.0


def is_voicemail(heard: str) -> bool:
    # "ड़" and friends come as one character or as two; compare them alike.
    text = unicodedata.normalize("NFC", heard).replace("\u2019", "'")

    return VOICEMAIL.search(re.sub(r"[\s.,!?।]+", " ", text)) is not None


class ScreeningAgent(Agent):
    """
    The agent, with the model's text scrubbed on its way out.

    Filtered at the LLM node, not the TTS node, so one pass covers the voice,
    the live transcript and the history the extraction later reads.
    """

    def __init__(self, *, on_end_call: Callable[[], None], **kwargs: Any) -> None:
        super().__init__(**kwargs)
        self._on_end_call = on_end_call

    async def llm_node(self, chat_ctx, tools, model_settings):  # type: ignore[override]
        buffer = ""
        ended = False

        def scrub(text: str, final: bool = False) -> str:
            nonlocal buffer, ended

            # Everything after the marker is the rest of it — "()", "]" in a
            # later chunk — or chatter after the goodbye. Neither is spoken.
            if ended:
                return ""

            buffer += text
            marker = buffer.lower().find("end_call")

            if marker != -1:
                ended = True
                out = END_CALL_TEXT.sub("", buffer[: marker + len("end_call")])
                buffer = ""
                logger.info("model wrote end_call as text; hanging up")
                self._on_end_call()

                return out

            keep = 0 if final else _held_back(buffer)
            out, buffer = buffer[: len(buffer) - keep], buffer[len(buffer) - keep :]

            return out

        async for chunk in Agent.default.llm_node(self, chat_ctx, tools, model_settings):
            if isinstance(chunk, str):
                chunk = scrub(chunk)
            elif isinstance(chunk, llm_module.ChatChunk) and chunk.delta and chunk.delta.content:
                chunk.delta.content = scrub(chunk.delta.content)

            yield chunk

        tail = scrub("", final=True)

        if tail:
            yield tail


async def converse(ctx: JobContext, meta: dict[str, Any], call_id: str | None) -> None:
    """
    The conversation itself, once there is someone on the other end — a worker
    who answered the phone, or you in console mode. Identical either way, which
    is the whole point: a rehearsal exercises the real script.
    """
    # Set when the agent decides it is done. A prompt cannot hang up a phone —
    # telling the model in the instructions to "end the call" achieves nothing
    # on its own — so it gets an actual tool to call, and this is what it sets.
    finished = asyncio.Event()

    @function_tool
    async def end_call() -> str:
        """
        Hang up the phone. Call this as soon as the call is finished: you have
        asked all the screening questions; or they are not interested; or they
        asked to be called back; or the applicant is not the one on the line.
        Say your goodbye first, then call this.
        """
        logger.info("agent ended the call", extra={"call_id": call_id})
        finished.set()

        # The model is told that the line drops after its next sentence, so a
        # model that called the tool before saying goodbye (gpt-5.4-mini does
        # this about half the time) says it now, in the follow-up turn the
        # tool result starts — and converse() below waits for that speech.
        return (
            "The line will drop after your next sentence. If you have not said "
            "goodbye yet, say it now in one short sentence. If you already said "
            "it, reply with nothing."
        )

    session = AgentSession(
        stt=build_stt(meta),
        llm=build_llm(),
        tts=build_tts(meta),
        turn_handling={
            # A phone line has no echo cancellation on our side: the worker's
            # handset leaks our own voice back to us, and a worksite adds a
            # compressor, a horn and three other people talking. Left at
            # LiveKit's default of zero words, any of that counts as the worker
            # interrupting, and the agent stops mid-sentence and restarts —
            # which is what "the voice keeps stopping" turned out to mean.
            #
            # Two words was the first attempt and was not enough. A recorded
            # call shows why: the agent's own turns come back truncated
            # mid-word in the transcript — "Theek hai," / "Aapka samay suna. Ab
            # aapko" — cut by the worker saying "haan ji", which is exactly two
            # words. On a phone call that is not an interruption, it is
            # backchannel: the noise a person makes to show they are still
            # listening. Hindi is full of it — haan ji, achha, hmm, theek hai.
            #
            # Three words and 0.8s lets those through while a real interruption
            # ("nahi nahi, main abhi busy hoon") still stops the agent. Raise
            # it further only against a recording, not a hunch.
            #
            # 2026-11-16, call #13: a "ठीक है" over the first KYC step still cut
            # it at "सबसे पहले Super Karigar का". Since livekit-agents 1.8 the
            # session auto-picks an ML ("adaptive") interruption detector,
            # which does not go by the word count above. "vad" mode keeps
            # interruptions to these thresholds, and four words/1.2 s lets
            # "ओके कर लिया" through as backchannel while "नहीं नहीं, मैं अभी
            # busy हूँ" still stops the agent. A speech that did stop for a
            # sound that turned out to be nothing resumes after 1.5 s.
            "interruption": {
                "mode": "vad",
                "min_words": 4,
                "min_duration": 1.2,
                "resume_false_interruption": True,
                "false_interruption_timeout": 1.5,
            },
            # Start synthesising while the turn is still being confirmed, not
            # after. The LLM sits on the other side of the internet and the
            # first audio frame is the one the worker is waiting through in
            # silence; everything after it streams.
            "preemptive_generation": {"enabled": True, "preemptive_tts": True},
            # Wait longer for the transcript than LiveKit's streaming default
            # of 0.3s. Sarvam's STT is more accurate than Inworld's on phone
            # audio and slower with it, and at 0.3s the agent kept committing
            # the turn before the words arrived — the log says so outright:
            # "transcript arrives after turn has been committed". The damage
            # shows up in the transcript as a worker's answer split across two
            # turns, so "26 tareekh, morning 6 baje" reached the model as a
            # stray number and then a time, and the slot came out wrong.
            #
            # The cost is real: this is silence the worker hears after they
            # stop talking. 0.7s is about the length of a natural pause, and
            # max_delay still ends the turn on someone who trails off.
            "endpointing": {"min_delay": 0.7, "max_delay": 3.0},
        },
        # Ten seconds of silence from the worker counts as "away" — see the
        # nudge below. LiveKit's default of fifteen is a long time on a phone.
        user_away_timeout=10.0,
    )

    # Talk time starts here, when the worker has answered: what the employer
    # is charged for, so ringing and the extraction afterwards stay out of it.
    talk_started = time.monotonic()

    await session.start(
        room=ctx.room,
        agent=ScreeningAgent(
            instructions=meta["instructions"], tools=[end_call], on_end_call=finished.set
        ),
        # LiveKit's own recorder: the worker's audio and ours, side by side, to
        # audio.ogg in the job's session directory, closed when the session is.
        # Audio only. Traces, logs and transcript would go to LiveKit Cloud,
        # which a self-hosted server does not have anyway.
        record={"audio": True, "traces": False, "logs": False, "transcript": False},
    )

    # The call ends on whichever comes first: the worker hangs up, the agent
    # decides it is done, or the backstop fires.
    #
    # Listening starts before the greeting, not after. A worker who hangs up
    # while it is still playing (the commonest early hang-up there is) fired
    # this event before anything was subscribed, so the call sat "open" until
    # LiveKit cancelled the job, and then tried to hang up a room already gone.
    disconnected = asyncio.Event()
    ctx.room.on("participant_disconnected", lambda _: disconnected.set())

    # The other half of the gpt-5.4-mini habit: a reply that is the goodbye
    # but no end_call. The worker, told goodbye, says nothing more, so no
    # turn ever comes in which the model would call the tool, and the line
    # sits open until the backstop. When the worker has been quiet for the
    # away timeout, the model is asked once: hang up if the call is over,
    # else check they are still there. One nudge at a time.
    nudging = False

    async def nudge_if_quiet() -> None:
        nonlocal nudging

        try:
            # Let whatever the agent is saying finish, then give the worker a
            # moment to answer it before deciding they have gone quiet.
            if (speech := session.current_speech) is not None:
                await speech.wait_for_playout()
                await asyncio.sleep(6)

            # Nothing to do if the call ended meanwhile, the worker is talking,
            # or the agent is already mid-reply (a nudge on top of that would
            # be two voices).
            if (
                finished.is_set()
                or disconnected.is_set()
                or session.user_state == "speaking"
                or session.agent_state != "listening"
            ):
                return

            # Never before the worker has said anything: the first silence is
            # the phone being picked up, a caller tune, a sleeve. The script's
            # own rule (ask up to two more times) covers that; the nudge is
            # for the end of a call, not the start.
            if not spoke.is_set():
                return

            logger.info("worker quiet; asking the model to wrap up or check in", extra={"call_id": call_id})
            session.generate_reply(
                instructions=(
                    "The person has said nothing for a while. Call the end_call tool now, and say "
                    "nothing more, ONLY if you have already said your goodbye. In every other case "
                    "do not end the call: ask, in one short sentence in the call's language, whether "
                    "they are still there, and if they are, carry on from where you were."
                ),
            )
        finally:
            nudging = False

    spoke = asyncio.Event()

    def on_user_state(ev: Any) -> None:
        nonlocal nudging

        state = getattr(ev, "new_state", None)

        if state == "speaking":
            spoke.set()

        if state == "away" and not nudging and not finished.is_set():
            nudging = True
            asyncio.create_task(nudge_if_quiet())

    session.on("user_state_changed", on_user_state)

    # A session that dies under us — a vendor refusing (Sarvam answered 402
    # "No credits available" on 2026-11-16 and the agent fell silent), a dead
    # key, a model gone — closes with an error. Before this the call then sat
    # on the line in silence until the 300 s backstop and was reported as a
    # completed call with an "unclear" outcome. Now it ends at once and is
    # reported as failed, with the vendor's words, so the row says why.
    broken = asyncio.Event()
    broken_reason = ""

    def on_close(ev: Any) -> None:
        nonlocal broken_reason

        error = getattr(ev, "error", None)

        if error is None or broken.is_set():
            return

        broken_reason = f"{type(error).__name__}: {getattr(error, 'error', error)}"[:200]
        logger.error("session closed on an error; ending the call", extra={"call_id": call_id, "reason": broken_reason})
        broken.set()

    session.on("close", on_close)

    # An answering machine: hang up at once instead of asking it, over and
    # over, whether it opened the account (140 seconds of call #94). Read from
    # the live transcript, not left to the model, which takes it for a person
    # on a bad line.
    voicemail = asyncio.Event()
    heard: list[str] = []

    def on_transcript(ev: Any) -> None:
        text = getattr(ev, "transcript", "") or ""

        if voicemail.is_set() or time.monotonic() - talk_started > VOICEMAIL_WINDOW:
            return

        # A greeting read out in pieces still makes one sentence.
        if is_voicemail(" ".join([*heard, text])):
            heard.append(text)
            logger.info("reached a voicemail; hanging up", extra={"call_id": call_id})
            voicemail.set()
        elif getattr(ev, "is_final", False):
            heard.append(text)

    session.on("user_input_transcribed", on_transcript)

    # The fixed opening line. Said, not generated, so every worker hears the
    # same introduction and the same check that it is the right person.
    # Not waited out on a machine: it is hung up on mid-greeting.
    greeting = asyncio.create_task(_say(session, meta["greeting"]))
    await asyncio.wait(
        [greeting, voiced := asyncio.create_task(voicemail.wait())],
        return_when=asyncio.FIRST_COMPLETED,
    )
    voiced.cancel()

    if greeting.done():
        greeting.result()
    else:
        greeting.cancel()

    waits = [
        asyncio.create_task(voicemail.wait()),
        asyncio.create_task(disconnected.wait()),
        asyncio.create_task(finished.wait()),
        asyncio.create_task(broken.wait()),
    ]
    timed_out = False

    try:
        await asyncio.wait_for(
            asyncio.wait(waits, return_when=asyncio.FIRST_COMPLETED),
            timeout=MAX_CALL_SECONDS,
        )
    except asyncio.TimeoutError:
        timed_out = True
        logger.warning(
            "call hit the maximum duration and was cut off",
            extra={"call_id": call_id, "seconds": MAX_CALL_SECONDS},
        )
    except asyncio.CancelledError:
        # Ctrl+C in console mode. Still report — the transcript up to here is
        # exactly what we wanted to look at.
        pass
    finally:
        for wait in waits:
            wait.cancel()

    # Let the goodbye actually reach the worker before the line drops. Only
    # worth waiting on when we are the ones ending the call — the agent chose
    # to, or the backstop fired: if the worker already hung up there is nobody
    # left to hear it.
    if (finished.is_set() or timed_out) and not voicemail.is_set() and not disconnected.is_set() and not broken.is_set():
        # Stop listening before waiting. The goodbye used to be as
        # interruptible as any other reply, so a worker saying "ठीक है, ठीक
        # है" over it — four words, past the interruption threshold — stopped
        # it at "आपकी सारी बातें मैंने note कर". The agent had already decided
        # to end, so a second later the line dropped mid-sentence. With the
        # input off, nothing said now can cut the goodbye short, or start a
        # fresh reply after it that the hang-up would then cut instead.
        try:
            session.input.set_audio_enabled(False)
        except Exception:
            logger.warning("could not stop listening for the goodbye", extra={"call_id": call_id})

        # The speech playing now, not drain(). By the time end_call lands the
        # LLM has long finished, but the goodbye is still being spoken — and
        # a model that recaps the whole call makes that 15–20 seconds, which
        # drain()'s old 15s ceiling cut off mid-word ("आपने समय दिया, इसके").
        # 30s is the backstop on a stuck playout, not the expected wait.
        async def goodbye() -> None:
            # A model that called end_call before its goodbye is now being
            # asked for it (see the tool's return value): the follow-up turn
            # shows as "thinking" and then as a speech. Wait for that to
            # start — briefly, since a model that already said goodbye
            # answers the tool with nothing and goes straight to listening.
            for tick in range(100):
                if session.current_speech is not None:
                    break

                if tick > 15 and session.agent_state not in ("thinking", "speaking"):
                    break

                await asyncio.sleep(0.1)

            while (speech := session.current_speech) is not None:
                # An interruption detected just before the input went off
                # would still land on this speech; refusing it here closes
                # that gap. Raises only if it has already been interrupted,
                # and then there is nothing left to protect.
                with contextlib.suppress(RuntimeError):
                    speech.allow_interruptions = False

                await speech.wait_for_playout()

                if session.current_speech is speech:
                    break

        try:
            await asyncio.wait_for(goodbye(), timeout=30)
        except (asyncio.TimeoutError, asyncio.CancelledError):
            logger.warning("goodbye did not finish before hangup", extra={"call_id": call_id})

    # Actually hang up. `ctx.shutdown()` below only takes the agent out of the
    # room; the worker's phone is a SIP participant in its own right and stays
    # connected to an empty room, listening to silence, until they give up and
    # hang up themselves — which is what "call cut nahi hoti" was. Deleting the
    # room disconnects every participant, and for the SIP one that is a BYE to
    # the carrier. Skipped when the worker already left: nothing to hang up.
    if not disconnected.is_set():
        # Playout ends when the last frame leaves us, not when it has crossed
        # the carrier and the handset's jitter buffer, and a mobile network
        # can hold audio for most of a second. Two seconds of slack keeps the
        # last word of the goodbye; a moment of silence before the click is
        # what a person leaves anyway.
        # A machine gets no such courtesy.
        if not voicemail.is_set():
            await asyncio.sleep(2)

        try:
            await ctx.api.room.delete_room(api.DeleteRoomRequest(room=ctx.room.name))
        except Exception:
            logger.exception("could not hang up the call", extra={"call_id": call_id})

    talk_seconds = round(time.monotonic() - talk_started)

    # Registered rather than awaited here, and that is the difference between
    # a result and an "extraction_failed".
    #
    # The moment the worker hangs up, LiveKit starts shutting the job down and
    # gives the entrypoint fifteen seconds to return before cancelling it
    # (ipc/job_proc_lazy_main.py). Reading the transcript back through the LLM
    # and then POSTing the webhook, with retries, does not reliably fit in
    # what is left of that budget after draining — and when the cancel lands
    # mid-request the LLM returns an empty string, which arrives here as a
    # JSONDecodeError at character 0 and tells you nothing about why.
    #
    # Shutdown callbacks run after the room is disconnected and are awaited
    # together without a per-callback timeout, so this is the one place the
    # work is allowed to take as long as it takes. Nothing in it needs the
    # room: the transcript is already in memory and the rest is two HTTP
    # calls.
    #
    # The recording goes up last, on its own request: by now the session is
    # closed, so audio.ogg is complete, and a slow or failed upload cannot cost
    # the call its outcome.
    async def finish() -> None:
        if voicemail.is_set():
            # Nobody was reached: a missed call, which Laravel rings again and
            # never charges for. No model needed to read that.
            await report(
                call_id,
                status="no_answer",
                failure_reason="voicemail",
                transcript=transcript_of(session) or "user: " + " ".join(heard),
                duration_seconds=talk_seconds,
            )
        elif broken.is_set():
            await report(
                call_id,
                status="failed",
                failure_reason="agent_error: " + broken_reason,
                duration_seconds=talk_seconds,
            )
        else:
            await report(call_id, duration_seconds=talk_seconds, **await extract(session, meta))

        await upload_recording(call_id, ctx.session_directory / "audio.ogg")

    ctx.add_shutdown_callback(finish)
    ctx.shutdown()


async def _say(session: AgentSession, text: str) -> None:
    await session.say(text, allow_interruptions=True)


def transcript_of(session: AgentSession) -> str:
    return "\n".join(
        f"{item.role}: {item.text_content}"
        for item in session.history.items
        if getattr(item, "text_content", None)
    )


async def extract(session: AgentSession, meta: dict[str, Any]) -> dict[str, Any]:
    """
    Turn the conversation into the fields Laravel stores.

    Done in a second pass over the finished transcript rather than mid-call:
    the agent's job during the call is to sound like a person, and asking it to
    emit JSON while talking makes it stilted.
    """
    transcript = transcript_of(session)

    if not transcript.strip():
        return {"status": "failed", "failure_reason": "empty_transcript"}

    schema = json.dumps(meta["extraction_schema"], ensure_ascii=False)

    # Today's date, or the slot is unusable. Workers answer in relative time —
    # "kal subah", "parso", "Monday ko" — and a model with no idea what day it
    # is turns that into a guess. Laravel drops a slot in the past, so a wrong
    # guess silently costs the employer the interview time the worker gave.
    today = datetime.now(ZoneInfo(SCREENING_TIMEZONE))

    prompt = (
        "Read this screening call transcript and return ONLY a JSON object "
        f"matching this schema:\n{schema}\n\n"
        f"Right now it is {today:%A, %d %B %Y, %H:%M} IST. Resolve anything the "
        "worker said relative to that — kal, parso, agle Monday — into a real "
        "date.\n"
        "Where a field asks for a date and time, give it in IST as "
        "'YYYY-MM-DD HH:MM:SS'; anywhere else, such as the summary, write dates "
        "in plain words. Use null for anything the worker did not actually say "
        "— never guess a time.\n\n"
        f"Transcript:\n{transcript}"
    )

    # Built the 1.x way on purpose. `ChatContext().append(...)` and awaiting
    # `chat()` for a `.content` are the 0.x API: on livekit-agents 1.x the
    # first raises AttributeError and the second returns a stream, so every
    # extraction died in the `except` below and every call landed in the
    # database as a transcript with no outcome and no slot.
    chat_ctx = llm_module.ChatContext.empty()
    chat_ctx.add_message(role="user", content=prompt)

    try:
        answer = await session.llm.chat(chat_ctx=chat_ctx).collect()
        raw = answer.text or ""
        fields = json.loads(_json_object(raw))
    except Exception:
        # A call that happened but could not be parsed is still a completed
        # call — the employer can read the transcript and decide themselves.
        # It is flagged, though: a silent fallback here is what hid the API
        # mismatch above for weeks of live calls.
        #
        # `raw` is logged because without it this is undebuggable from the
        # outside: every failure looked identical in the database
        # ("extraction_failed") and identical in the log (a JSONDecodeError at
        # char 0), which says only that the string was not JSON — not whether
        # the model refused, wrapped it in prose, or returned nothing at all.
        # The model answers this prompt correctly when asked directly, so the
        # difference is something about the call that ends around it, and the
        # text is the only witness.
        logger.exception(
            "extraction failed",
            extra={"call_id": meta["room"], "raw_answer": locals().get("raw", "<no response>")},
        )
        return {
            "status": "completed",
            "transcript": transcript,
            "failure_reason": "extraction_failed",
        }

    return {
        "status": "completed",
        "outcome": fields.get("outcome"),
        "proposed_interview_at": fields.get("proposed_interview_at"),
        "proposed_mode": fields.get("proposed_mode"),
        "summary": fields.get("summary"),
        "transcript": transcript,
    }


def _json_object(text: str) -> str:
    """
    Dig the JSON object out of whatever the model actually said.

    Asking for "ONLY a JSON object" gets one most of the time and something
    around one the rest of the time: a ```json fence, a sentence of preamble,
    or both. None of that is worth losing a call's outcome over — the employer
    would otherwise get a transcript and no answer.

    Falls back to the outermost braces, which is enough for a flat object and
    for a nested one, and raises nothing itself: an empty or brace-less string
    goes to json.loads unchanged so the caller's handler logs what came back.
    """
    cleaned = text.strip()

    if cleaned.startswith("```"):
        cleaned = cleaned.split("\n", 1)[-1].rsplit("```", 1)[0].strip()

    start, end = cleaned.find("{"), cleaned.rfind("}")

    return cleaned[start : end + 1] if 0 <= start < end else cleaned


async def report(call_id: str | None, **fields: Any) -> None:
    """
    Hand the result to Laravel. Fire and forget is not good enough — if this
    POST is lost the call row stays stuck in 'dialing' forever, so it retries.
    """
    payload = {"call_id": call_id, **{k: v for k, v in fields.items() if v is not None}}

    # A rehearsal with no call row behind it: print what would have been sent
    # rather than posting a result Laravel cannot match to anything.
    if not call_id:
        print(json.dumps(payload, indent=2, ensure_ascii=False))
        return

    async with aiohttp.ClientSession() as http:
        for attempt in range(3):
            try:
                async with http.post(
                    WEBHOOK_URL,
                    json=payload,
                    headers={"X-Screening-Signature": WEBHOOK_SECRET},
                    timeout=aiohttp.ClientTimeout(total=10),
                ) as response:
                    if response.status < 300:
                        return

                    logger.error("webhook rejected %s: %s", response.status, await response.text())
            except aiohttp.ClientError:
                logger.exception("webhook unreachable")

            await asyncio.sleep(2**attempt)


def to_mp3(source: Path) -> Path:
    """
    The recorder's stereo Ogg (worker in one ear, agent in the other) as a
    mono MP3: both voices in both ears, which is how a phone call sounds, and
    a format every browser and phone plays. Ogg does not play on an iPhone.
    48 kbps is plenty for audio that crossed a phone line; ~1 MB for 3 min.
    """
    target = source.with_suffix(".mp3")

    with av.open(str(source)) as inp, av.open(str(target), "w", format="mp3") as out:
        stream = out.add_stream("libmp3lame", rate=24000, layout="mono")
        stream.bit_rate = 48_000
        resampler = av.AudioResampler(format="fltp", layout="mono", rate=24000)

        def write(frame: av.AudioFrame | None) -> None:
            for resampled in resampler.resample(frame):
                for packet in stream.encode(resampled):
                    out.mux(packet)

        for frame in inp.decode(audio=0):
            frame.pts = None
            write(frame)

        write(None)
        for packet in stream.encode(None):
            out.mux(packet)

    return target


async def upload_recording(call_id: str | None, source: Path) -> None:
    """
    Send the call's audio to Laravel, which keeps it on BunnyCDN. Best effort:
    the result is already in, and a call without its recording is still a
    call, so this logs and gives up rather than holding the job open.
    """
    if not call_id:
        # A rehearsal: nothing to attach it to. `console --record` keeps the
        # file in the console's session directory if you want to listen.
        return

    if not source.is_file():
        logger.warning("no recording to upload", extra={"call_id": call_id})
        return

    try:
        recording = await asyncio.to_thread(to_mp3, source)
    except Exception:
        logger.exception("could not convert the recording", extra={"call_id": call_id})
        return

    async with aiohttp.ClientSession() as http:
        for attempt in range(3):
            form = aiohttp.FormData()
            form.add_field("call_id", call_id)
            form.add_field(
                "recording",
                recording.read_bytes(),
                filename=f"{call_id}.mp3",
                content_type="audio/mpeg",
            )

            try:
                async with http.post(
                    RECORDING_URL,
                    data=form,
                    headers={"X-Screening-Signature": WEBHOOK_SECRET, "Accept": "application/json"},
                    timeout=aiohttp.ClientTimeout(total=60),
                ) as response:
                    if response.status < 300:
                        return

                    logger.error(
                        "recording upload rejected %s: %s", response.status, await response.text()
                    )
            except aiohttp.ClientError:
                logger.exception("recording upload failed")

            await asyncio.sleep(2**attempt)


if __name__ == "__main__":
    cli.run_app(
        WorkerOptions(
            entrypoint_fnc=entrypoint,
            # Must match LIVEKIT_AGENT_NAME in Laravel, or dispatches go
            # nowhere and every call silently times out.
            agent_name=os.getenv("LIVEKIT_AGENT_NAME", "screening-agent"),
            # Room for the shutdown callback above to finish. The default of
            # ten seconds is the supervisor's patience before it kills the
            # process, and the extraction plus the webhook's retries can
            # outlast it on a slow round trip — at which point the call is
            # over, the transcript is gone, and Laravel still has the row on
            # "dialing".
            shutdown_process_timeout=60.0,
        )
    )
