"""
Voicemail: recognised, hung up on, reported as a missed call.

    .venv/bin/python -m unittest test_voicemail
"""

import asyncio
import json
import os
import time
import unittest
from types import SimpleNamespace as NS
from unittest import mock

os.environ.setdefault("SCREENING_WEBHOOK_URL", "http://127.0.0.1:9/none")
os.environ.setdefault("SCREENING_WEBHOOK_SECRET", "test")

import agent  # noqa: E402

MACHINES = [
    "अब द कॉल राइट नाउ. दिस इज़ माय ट्रू कॉलर वॉइसमेल. प्लीज़ लीव योर म",
    "Your call has been forwarded to voicemail. The person you're trying to reach is not available.",
    "At the tone, please record your message.",
    "Please leave a message after the beep",
    "प्लीज़ लीव अ मैसेज आफ्टर द बीप",
    "कृपया बीप के बाद अपना संदेश छोड़ें",
    "आप जिस व्यक्ति से संपर्क करना चाहते हैं वह अभी उपलब्ध नहीं है",
]

PEOPLE = [
    "हाँ जी, हो रही है।",
    "मुझे मैसेज कर दीजिए, अभी काम पर हूँ",
    "रिकॉर्ड क्यों कर रहे हो?",
    "वह अभी नहीं है, बाद में कॉल करना",
    "message bhej do, main dekh lunga",
    "मेल आईडी नहीं है मेरे पास",
    "ऐसे कोई एप ही नहीं है मेरे पास।",
    "आप जिस एप की बात कर रहे हैं वो खुल नहीं रहा",
    "फ़ोटो लीव कर दिया",
    "आप जिस नंबर पर कॉल कर रहे हैं वो मेरे भाई का है",
]


class Phrases(unittest.TestCase):
    def test_machines(self):
        for text in MACHINES:
            self.assertTrue(agent.is_voicemail(text), text)

    def test_people(self):
        for text in PEOPLE:
            self.assertFalse(agent.is_voicemail(text), text)


class FakeSession:
    """Says the greeting for five seconds while the other side talks."""

    lines: list[tuple[float, str]] = []

    def __init__(self, **_):
        self.handlers, self.history, self.current_speech = {}, NS(items=[]), None
        self.user_state = self.agent_state = "listening"
        self.input = NS(set_audio_enabled=lambda _: None)

    def on(self, event, handler):
        self.handlers[event] = handler

    async def start(self, **_):
        async def talk():
            for wait, text in self.lines:
                await asyncio.sleep(wait)
                self.handlers["user_input_transcribed"](NS(transcript=text, is_final=True))

        self.talking = asyncio.create_task(talk())

    async def say(self, *_, **__):
        await asyncio.sleep(5)


async def ring(lines, hangs_up_after=None):
    FakeSession.lines = lines
    callbacks, reports, room_events = [], [], {}
    delete = mock.AsyncMock()
    ctx = NS(
        room=NS(name="screening-kyc-1-x", on=lambda e, f: room_events.__setitem__(e, f)),
        api=NS(room=NS(delete_room=delete)),
        session_directory=agent.Path("/nonexistent"),
        add_shutdown_callback=callbacks.append,
        shutdown=lambda: None,
    )

    async def report(call_id, **fields):
        reports.append(fields)

    if hangs_up_after:
        asyncio.get_running_loop().call_later(
            hangs_up_after, lambda: room_events["participant_disconnected"](None)
        )

    began = time.monotonic()
    with (
        mock.patch.multiple(
            agent, AgentSession=FakeSession, build_stt=mock.Mock(), build_llm=mock.Mock(),
            build_tts=mock.Mock(), report=report, upload_recording=mock.AsyncMock(),
            extract=mock.AsyncMock(return_value={"status": "completed", "outcome": "will_verify"}),
        ),
    ):
        await agent.converse(ctx, {"instructions": "x", "greeting": "x", "room": "x"}, "screening-kyc-1-x")
        took = time.monotonic() - began
        for callback in callbacks:
            await callback()

    return took, reports, delete


class Calls(unittest.IsolatedAsyncioTestCase):
    async def test_hangs_up_on_a_machine_mid_greeting(self):
        took, reports, delete = await ring([(0.3, "Please leave a"), (0.3, "message after the tone")])
        self.assertLess(took, 2)
        delete.assert_awaited_once()
        self.assertEqual(("no_answer", "voicemail"), (reports[0]["status"], reports[0]["failure_reason"]))
        self.assertIn("after the tone", reports[0]["transcript"])
        json.dumps(reports)

    async def test_stays_on_the_line_with_a_person(self):
        took, reports, delete = await ring([(0.3, "हाँ जी बोलिए")], hangs_up_after=6)
        self.assertGreater(took, 5)
        self.assertEqual("will_verify", reports[0]["outcome"])
        delete.assert_not_awaited()


class Voice(unittest.IsolatedAsyncioTestCase):
    """No voice, no call: tried before the phone rings."""

    async def dial(self, *clips):
        voice = NS(aclose=mock.AsyncMock(), synthesize=lambda *_, **__: NS(collect=mock.AsyncMock(side_effect=[clips_left.pop(0)])))
        clips_left, dialled = list(clips), mock.AsyncMock()
        report, converse = mock.AsyncMock(), mock.AsyncMock()
        ctx = NS(
            connect=mock.AsyncMock(), shutdown=mock.Mock(), api=NS(sip=NS(create_sip_participant=dialled)),
            wait_for_participant=mock.AsyncMock(return_value=NS(identity="worker")),
        )
        meta = {"room": "r", "dial": {"sip_trunk_id": "t", "sip_call_to": "+910000000000", "participant_identity": "worker", "participant_name": "x"}}

        with mock.patch.multiple(agent, load_metadata=lambda _: meta, build_tts=lambda _: voice, report=report, converse=converse):
            await agent.entrypoint(ctx)

        return dialled, report

    async def test_no_credit_rings_nobody(self):
        refused = agent.APIStatusError("Payment Required", status_code=402)
        dialled, report = await self.dial(refused, refused)
        dialled.assert_not_awaited()
        report.assert_awaited_once_with("r", status="failed", failure_reason="voice_down: 402 Payment Required")

    async def test_one_dropped_request_does_not_stop_the_call(self):
        dialled, _ = await self.dial(OSError("reset"), NS(duration=0.4))
        dialled.assert_awaited_once()


if __name__ == "__main__":
    unittest.main()
