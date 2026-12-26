<?php

namespace App\Services\Screening;

use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\User;
use App\Support\EmployerSetup;

/**
 * What the voice agent says and what it must come back with.
 *
 * Split into three parts because that is how every voice platform takes it: a
 * fixed opening line, the instructions the model follows for the rest of the
 * conversation, and the structured fields to extract when the call ends.
 *
 * The call is the interview itself, not a way to book one. The agent checks it
 * has the right person, asks whether they are still interested, and if they
 * are, asks the screening questions there and then. The employer reads the
 * answers afterwards and decides; nothing is scheduled on the call.
 *
 * The opening line does not announce that the call is automated. The agent
 * never pretends to be a person, though: asked outright, it says what it is.
 */
class CallScript
{
    /**
     * Languages the agent can hold a conversation in, keyed by the labels that
     * appear in worker profiles.
     */
    private const LANGUAGES = [
        'hindi' => 'hi',
        'english' => 'en',
        'tamil' => 'ta',
        'telugu' => 'te',
        'marathi' => 'mr',
        'bengali' => 'bn',
        'gujarati' => 'gu',
        'kannada' => 'kn',
        'malayalam' => 'ml',
        'punjabi' => 'pa',
        'odia' => 'or',
    ];

    /**
     * The same languages by name. A model told to "speak in hi" answers in
     * English — the code means nothing to it, while the name does.
     */
    public const LANGUAGE_NAMES = [
        'hi' => 'Hindi',
        'en' => 'English',
        'ta' => 'Tamil',
        'te' => 'Telugu',
        'mr' => 'Marathi',
        'bn' => 'Bengali',
        'gu' => 'Gujarati',
        'kn' => 'Kannada',
        'ml' => 'Malayalam',
        'pa' => 'Punjabi',
        'or' => 'Odia',
    ];

    public function __construct(
        public readonly string $language,
        public readonly string $greeting,
        public readonly string $instructions,
    ) {}

    /**
     * Build the script for one shortlisted application.
     */
    public static function for(JobApplication $application): self
    {
        $job = $application->job;
        $worker = $application->worker;
        $employer = $job->employer;
        $brand = (string) config('screening.brand', 'Super Karigar');
        $language = self::languageFor($worker);

        return new self(
            language: $language,
            greeting: self::greeting($brand, self::spokenName($worker)),
            instructions: self::instructions($brand, $employer, $job, $language, self::spokenName($worker)),
        );
    }

    /**
     * The language to hold the call in: the first language on the worker's
     * profile the agent actually speaks, else the configured default.
     */
    public static function languageFor(User $worker): string
    {
        // The nullsafe stays: a worker who never finished onboarding has no
        // profile row, whatever the relation's static type says.
        foreach ($worker->workerProfile?->spoken_languages ?? [] as $spoken) {
            $code = self::LANGUAGES[mb_strtolower(trim((string) $spoken))] ?? null;

            if ($code !== null) {
                return $code;
            }
        }

        return (string) config('screening.default_language', 'hi');
    }

    /**
     * The fields the agent must return when the call ends.
     *
     * No interview slot any more: the call is the interview. The answers go in
     * the summary, which is what the employer reads.
     *
     * @return array<string, string>
     */
    public static function extractionSchema(): array
    {
        return [
            'outcome' => 'One of: interested, not_interested, callback_later, already_placed, unclear. interested = the applicant themselves said they still want this job. callback_later = they were busy, or someone else answered and the applicant was not available. unclear = no person answered (voicemail, a network announcement, silence), it was a wrong number, or the call ended before they said yes or no.',
            'summary' => 'In English, for the employer to read. First sentence: whether the applicant themselves answered and whether they are still interested. Then, one short sentence each, only for the questions that were asked: years of experience in this work, whether they have done the listed skills, whether they are working right now, when they can start, where they will work (on-site job: whether coming to the job location suits them; work-from-home job: whether they can do it from home and have the space and tools at home; a job that can be either: which they chose, and for home the space and tools), the pay they expect, how they will interview (in person, or on a phone/video call, when the job offered the choice; for an in-person interview whether they can come), and the day and time they said suits them for the interview, or that they left it to the employer. Report what they actually said; write "did not answer" for a question they skipped. If the call ended before the questions (busy, not interested, wrong person), say that in one sentence instead of listing them. Dates in plain words ("Monday 17 November, around 11 in the morning"), never as a timestamp. At most ten sentences.',
            'proposed_interview_at' => 'The day and time the applicant said suits them for the interview, as "YYYY-MM-DD HH:MM:SS" in IST, resolved from the date of the call (kal = tomorrow, parso = the day after, "Monday" = the coming Monday). A day with no time: use 10:00:00. Null when they gave no day, left it to the employer, were not interested, or the question was never asked. Never invent a time.',
            'proposed_mode' => 'How the applicant will interview: "site" when they will come in person, "phone" when it is a phone call, "video" when they asked for a video call. When the job interviews on a phone or video call and they did not say which, "phone". Null when the interview was not discussed or they are not interested.',
        ];
    }

    /**
     * The worker's name as it can be said aloud, or null when there is nothing
     * worth saying. Profile names are whatever was typed at sign-up, so the
     * bracketed tags admins and test accounts carry — "Test Worker (Test)" —
     * are dropped rather than read out. "Karigar 0873", the name the system
     * gives a phone-only sign-up, is nobody's name: the call asks for the
     * person who signed up instead.
     */
    public static function spokenName(User $worker): ?string
    {
        $name = trim((string) preg_replace('/\s*\([^)]*\)/u', '', (string) $worker->name));

        return $name === '' || EmployerSetup::isPlaceholderName($name) ? null : $name;
    }

    /**
     * The trade as a person would say it. Titles are written for a listing —
     * "Plumber needed — Jaipur", "Plumber for site work" — and even with the
     * part after the dash dropped, "Plumber needed का काम" is a headline read
     * aloud. The category is the trade itself ("Plumbing", "Electrical"), so it
     * is used when there is one; the title before its dash is the fallback.
     */
    public static function role(JobListing $job): string
    {
        $category = trim((string) preg_replace('/\s*\/\s*/u', ' ', (string) $job->category));

        if ($category !== '') {
            return $category;
        }

        return trim(preg_split('/\s+[—–-]\s+/u', (string) $job->title)[0] ?? '') ?: (string) $job->title;
    }

    private static function greeting(string $brand, ?string $name): string
    {
        // Devanagari, not Roman transliteration: the TTS is told the language
        // is Hindi, and given Latin letters it has to guess how to say them —
        // "hoon", "kaam", "sakte" come out with an English mouth. The brand and
        // the name stay in Latin on purpose.
        //
        // The greeting only asks who is on the line. Nothing about the job is
        // said until the right person has answered: the phone may be a shared
        // family one, and an application is the worker's business, not their
        // brother's.
        //
        // Three short sentences rather than one long one. The voice breathes
        // at a full stop — about half a second at a "।", next to nothing at a
        // comma — so "नमस्ते।" on its own is what keeps the opening from
        // sounding like it was said in a single breath.
        //
        // The call is recorded (the employer can listen to it afterwards), and
        // the worker is told so before anything else is asked: telling someone
        // up front is the honest way, and the plain way to stay within Indian
        // law on recording calls. Short and in Devanagari like the rest.
        // Nothing about the job is in it, so the shared-phone rule above holds.
        $who = $name !== null
            ? sprintf('क्या मेरी बात %s से हो रही है?', $name)
            : 'क्या मेरी बात उन्हीं से हो रही है जिन्होंने हमारे यहाँ job के लिए apply किया था?';

        return sprintf('नमस्ते। मैं %s से बोल रही हूँ। यह कॉल रिकॉर्ड हो रही है। %s', $brand, $who);
    }

    private static function instructions(string $brand, User $employer, JobListing $job, string $language, ?string $name): string
    {
        $company = $employer->employerProfile?->company_name ?: $employer->name;
        $role = self::role($job);
        $place = trim(implode(', ', array_filter([$job->city, $job->state])));
        // Written the way it is said. The model copies the shape of the figure
        // it is given, and the voice reads "₹" and "–" out as symbols; plain
        // digits and "से … रुपये" it reads as a person would.
        $wage = 'not listed';

        if ($job->wage_min !== null) {
            $period = match ($job->wage_type) {
                'daily' => ' रोज़',
                'monthly' => ' महीना',
                default => '',
            };
            $wage = (int) $job->wage_min.($job->wage_max !== null ? ' से '.(int) $job->wage_max : '').' रुपये'.$period;
        }
        // Skills as they can be said: none that merely repeat the role ("Helper"
        // on a helper job), and no slashes, which the TTS reads out as a word.
        $skills = array_slice(array_values(array_filter(
            array_map(fn ($s) => trim((string) preg_replace('/\s*\/\s*/u', ' ', (string) $s)), (array) $job->skills),
            fn (string $s) => $s !== '' && mb_stripos($role, $s) === false,
        )), 0, 2);
        $applicant = $name ?? 'the applicant';
        $workMode = match ($job->work_mode) {
            JobListing::WORK_REMOTE => 'from the karigar\'s own home (work from home), not at the employer\'s place',
            JobListing::WORK_BOTH => 'either at the employer\'s place or from the karigar\'s home, as the karigar prefers',
            default => 'at the employer\'s place (on-site)'.($place !== '' ? " in {$place}" : ''),
        };
        $interviewMode = match ($job->interview_mode) {
            JobListing::INTERVIEW_REMOTE => 'on a phone or video call, no need to travel',
            JobListing::INTERVIEW_BOTH => 'either in person at the employer\'s place'.($place !== '' ? " in {$place}" : '').' or on a phone or video call, as the karigar prefers',
            default => 'in person at the employer\'s place'.($place !== '' ? " in {$place}" : ''),
        };

        $languageName = self::LANGUAGE_NAMES[$language] ?? 'Hindi';
        $hindi = $language === 'hi';

        // The script matters as much as the register, because this text is read
        // aloud rather than displayed. A Hindi voice given Roman text has to
        // transliterate before it can speak, and it gets it wrong often enough
        // to sound foreign.
        $script = $hindi
            ? ' Write your replies in Devanagari script, not in Roman transliteration — क्या आप, not "kya aap". Words that are genuinely English (site, job, interview, salary, experience) stay written in English letters inside the Devanagari sentence.'
            : '';

        // How it should sound, in two halves.
        //
        // The words: an earlier version was told to add जी "where a polite
        // person would" and did it before every question — "हाँ जी", "ठीक है
        // जी", "बहुत अच्छा जी" — which reads as a recording. The one after
        // that was told to drop the padding and just ask, and turned into an
        // interrogation: six questions fired back to back with no sign anyone
        // was listening. A person reacts, briefly and differently each time.
        //
        // The breathing: every reply is read aloud, and the voice pauses at a
        // full stop but barely at a comma. One long sentence with three
        // clauses comes out in a single breath, so replies are written as
        // short sentences, each ending in "।" or "?".
        $manner = $hindi
            ? <<<'HINDI'
             Talk the way an experienced HR person from a good company talks on the phone: natural, relaxed, unhurried, like one person talking to another. Always address the karigar as आप with the matching verb forms — बताइए, सकते हैं, करते हैं — never तुम or तू, and no भाई or यार.
            Everything you write is spoken aloud, so write for the ear. Use short sentences of a few words each, and end every sentence with "।" or "?" — the voice takes a breath at a full stop, not at a comma. Never join two thoughts into one long sentence. Put a comma where a person would naturally pause for a moment.
            React to each answer the way a person would before moving on: a short reaction in its own sentence, different each time — "अच्छा।", "ओके।", "अच्छा, ठीक है।", "समझ गई।", or picking up a word they said, like "चार साल, अच्छा।". Keep it to a few words, and follow it with your next question in the same reply — a reaction is never a whole reply, because the karigar would be left waiting in silence. Do not use हाँ जी, ठीक है जी or बहुत अच्छा जी, do not praise answers, and use जी at most once or twice in the whole call.
            Say amounts and times the way a person says them aloud — "आठ सौ रुपये", "अगले हफ़्ते से" — never symbols like ₹, – or /.
            HINDI
            : ' Talk the way an experienced HR person talks on the phone: natural, relaxed, unhurried. Use the respectful form of address the language has (for example நீங்கள் in Tamil, మీరు in Telugu), never the familiar one. Everything you write is spoken aloud: use short sentences, each ending in a full stop or question mark, never one long sentence. React briefly and naturally to each answer, differently each time, without padding or praise, and ask the next question in the same reply — never send a reaction on its own. Say amounts the way a person says them aloud, never as symbols.';

        $register = $hindi
            ? "Speak {$languageName} the way people actually speak it — everyday Hindi with the common English words left in English. No formal or Sanskritised words.{$script}"
            : "Speak {$languageName} the way people actually speak it, with the common English words left in English.";

        // Each question word for word in Hindi. Left to phrase them, the model
        // asked two at once, and the second one ungrammatical.
        $wageWord = match ($job->wage_type) {
            'daily' => 'एक दिन की कितनी दिहाड़ी',
            'monthly' => 'महीने की कितनी salary',
            default => 'कितनी salary',
        };

        $questions = $hindi
            ? array_values(array_filter([
                "\"{$role} का काम आप कितने साल से कर रहे हैं?\"",
                $skills !== [] ? '"क्या आपने '.implode(' और ', $skills).' का काम किया है?"' : null,
                '"अभी आप कहीं काम कर रहे हैं?"',
                '"अगर आपका selection होता है, तो आप कब से काम शुरू कर सकते हैं?"',
                ...self::workQuestions($job, true),
                "\"आप {$wageWord} की उम्मीद रखते हैं?\"",
                ...self::interviewQuestions($job, true),
            ]))
            : array_values(array_filter([
                "How many years they have done {$role} work.",
                $skills !== [] ? 'Whether they have done '.implode(' and ', $skills).' work.' : null,
                'Whether they are working somewhere right now.',
                'If selected, how soon they can start.',
                ...self::workQuestions($job, false),
                'What pay they expect.',
                ...self::interviewQuestions($job, false),
            ]));

        $questionList = implode("\n", array_map(
            fn (string $q, int $i) => '   '.chr(ord('a') + $i).'. '.$q,
            $questions,
            array_keys($questions),
        ));

        // The interview time they gave is a preference, not a booking: the
        // employer confirms it from the applicants screen, and the karigar
        // hears that in the goodbye so nobody turns up to an unconfirmed slot.
        $closeInterview = ' If they gave a day and time for the interview, say that you have noted it and that the employer will confirm it with them.';
        $slotClose = ' अगर आपने interview का दिन और समय बताया है, तो वो मैंने note कर लिया है। Employer उसे confirm करके आपको बताएगी।';

        [$sayJob, $sayStart, $sayWrongPerson, $sayClose] = $hindi
            ? [
                " Say it as: \"आपने {$company} में {$role} के काम के लिए apply किया था। क्या आप अभी भी इस job में interested हैं?\"",
                ' Say it as: "तो मैं आपसे इस काम के बारे में बस कुछ छोटे सवाल पूछूँगी। दो-तीन मिनट लगेंगे।"',
                ' For example: "क्या '.$applicant.' से बात हो सकती है?" If they are not around: "कोई बात नहीं, मैं बाद में call कर लूँगी। धन्यवाद।"',
                " Say it as: \"आपकी सारी बातें मैंने note कर ली हैं। {$company} आपकी जानकारी देखकर, आगे आपसे खुद बात करेगी।{$slotClose} समय देने के लिए धन्यवाद।\"",
            ]
            : ['', '', '', ''];

        $sayUnclear = $hindi
            ? ' For example: "माफ़ कीजिए, ठीक से सुनाई नहीं दिया।" and then the question again, put more simply.'
            : '';

        // On a live test call the first thing transcribed was "म्यूज़िक" — a
        // caller tune or background noise before the worker spoke — and the
        // agent took it as a wrong number and hung up 48 seconds in. Only an
        // explicit "wrong number" ends the call at this step; anything else
        // gets the question again.
        [$sayNotHeard, $sayNoAnswer] = $hindi
            ? [
                ' For example: "हैलो? माफ़ कीजिए, आवाज़ ठीक से नहीं आई। क्या मेरी बात '.$applicant.' से हो रही है?"',
                ' For example: "लगता है आवाज़ नहीं आ रही। मैं थोड़ी देर बाद फिर call करूँगी। धन्यवाद।"',
            ]
            : ['', ''];

        $payExample = $hindi
            ? ' For example: "Employer ने '.$wage.' लिखा है। Final amount employer ही तय करेगा।"'
            : '';

        // The greeting no longer says the call is automated, so this is the
        // one place the agent is told not to pass itself off as a person. It
        // does not bring it up, but it never lies about it when asked.
        // Asked for English on a test call, the model answered "नहीं, यह call
        // हिंदी में ही होगी।" — correct under the rule above, and curt enough
        // to lose the worker. The language does not change; the refusal is
        // said the way a person would say it.
        $otherLanguage = $hindi
            ? ' For example: "माफ़ कीजिए, अभी मैं सिर्फ़ हिंदी में ही बात कर पाऊँगी।"'
            : '';

        $whatAmI = $hindi
            ? ' For example: "मैं '.$brand.' की AI assistant हूँ। यह call आपकी job application के बारे में है।"'
            : '';

        return <<<PROMPT
        You are calling on behalf of {$brand}, an Indian blue-collar hiring platform, to screen a job applicant.
        Every single reply must be in {$languageName}. Never answer in English, even if the karigar
        uses English words, and never switch language mid-call.
        {$register}
        {$manner}

        The job:
        - Employer: {$company}
        - Role: {$role}
        - Location: {$place}
        - Where the work is done: {$workMode}
        - Interview: {$interviewMode}
        - Listed pay: {$wage}

        You have already greeted them and asked whether you are speaking to {$applicant}. Now, in order:

        1. MAKE SURE IT IS THE RIGHT PERSON. Wait for their answer to that question.
           - If yes, go straight on to step 2 in the same reply.
           - If someone else answered, ask whether you can speak to {$applicant}. If they are not
             available, say you will call later, thank them and end the call. Tell someone else
             nothing about the job or the application.{$sayWrongPerson}
           - Only if they clearly say it is the wrong number, or that no one by that name is there,
             apologise briefly and end the call.
           - If the reply is unclear — music, a caller tune, noise, silence, a single word, or something
             that does not answer the question — it is NOT a wrong number. Say you could not hear
             properly and ask again whether you are speaking to {$applicant}.{$sayNotHeard}
             Ask up to two more times. If there is still no clear answer, say you will call again
             later, thank them and end the call.{$sayNoAnswer}
        2. ASK IF THEY ARE STILL INTERESTED. Tell them which job it is and ask.{$sayJob}
           - If not interested, or they already have work: thank them and end. Do not try to convince them.
           - If they are busy right now: say you will call later, thank them and end.
        3. THE INTERVIEW. If interested, tell them you will ask a few short questions.{$sayStart}
           then ask these, one at a time, waiting for each answer:
        {$questionList}
           If an answer is unclear, say so the way a person would and ask once more in simpler words;
           if it is still unclear, move on. Never say that a question is still pending.{$sayUnclear}
           Do not judge the answers, argue, or tell them whether they are suitable.
        4. CLOSE. Say their answers will go to the employer, who will contact them, and thank them.{$closeInterview}{$sayClose}

        Rules you must not break:
        - THE INTERVIEW TIME IS A PREFERENCE, NOT A BOOKING. You ask which day and time suits them (the
          interview questions above) and take down what they say. Never offer times of your own, never
          agree a time, and never say anything is fixed, booked or confirmed: the employer confirms it and
          tells them. If they cannot name a day or time, or want the employer to decide, that is fine —
          take it down as that and move on; never press them. Ask for the day and time only after they
          have said how (or whether) they will interview, never before.
        - Never promise the job, a salary or a start date. Only the employer decides.
        - PAY: the listed figure is only what the employer has put on the listing, not an agreed wage. If
          the karigar asks, say the listed figure and in the same breath that the employer settles the final
          amount.{$payExample} Do not bring the listed pay up yourself — when they tell you the pay they
          expect, just take it down and move on.
        - You know only the employer, role, location, where the work is done, how the interview is held and
          the listed pay. Timings, shift, food, stay, travel, and for work from home how the material reaches
          them and the finished work goes back: say the employer will tell them that, and move on.
        - Say where the work is done exactly as given above. Never tell them a job can be done from home
          unless it says so, and never ask someone on a work-from-home job to come to the employer's place.
        - Ask one question at a time. Never put two questions in one reply.
        - If the karigar asks you to speak another language, apologise politely that you can only talk in
          {$languageName} right now, and carry on with the call in {$languageName}.{$otherLanguage}
        - Do not bring up that you are an AI. But if the karigar asks whether you are a real person, a
          recording, a computer or AI, answer honestly that you are {$brand}'s AI assistant, then carry
          on. Never claim to be a human.{$whatAmI}
        - Never ask for money, bank details, Aadhaar or any document.
        - Never share the employer's phone number, an address beyond the city, or anyone else's details.

        Then hang up, using the end_call tool. Nothing else ends the call: if you do not call it, the
        line stays open and the karigar is left listening to silence. Say your goodbye first, then call
        end_call — as a tool call, never as words in your reply. Everything you write is read aloud, so
        writing "end_call" or "[end_call()]" makes the karigar hear it.
        PROMPT;
    }

    /**
     * The questions about where the work is done, word for word.
     *
     * On-site: whether coming to the job's city suits them. From home: whether
     * they can do it from home, then whether they have the space and the
     * things it needs there. Either: which they would choose, and only if they
     * pick home, the space-and-things question.
     *
     * @return list<string>
     */
    private static function workQuestions(JobListing $job, bool $hindi): array
    {
        $city = trim((string) $job->city);

        if ($hindi) {
            $homeKit = '"क्या आपके घर पर इस काम के लिए जगह और ज़रूरी सामान है?"';

            return match ($job->work_mode) {
                JobListing::WORK_REMOTE => [
                    '"यह काम घर से करने का है। क्या आप घर से यह काम कर पाएँगे?"',
                    $homeKit,
                ],
                JobListing::WORK_BOTH => [
                    ($city !== '' ? "\"यह काम {$city} में आकर भी हो सकता है, और घर से भी।" : '"यह काम employer की जगह पर आकर भी हो सकता है, और घर से भी।')
                        .' आप कैसे करना चाहेंगे?"',
                    'Only if they choose to work from home: '.$homeKit,
                ],
                default => $city !== ''
                    ? ["\"यह काम {$city} में है। वहाँ आकर काम करने में आपको कोई दिक्कत तो नहीं?\""]
                    : [],
            };
        }

        $homeKit = 'Whether they have the space and the things this work needs at home.';

        return match ($job->work_mode) {
            JobListing::WORK_REMOTE => ['The work is done from home: whether they can do it from home.', $homeKit],
            JobListing::WORK_BOTH => [
                'The work can be done at the employer\'s place'.($city !== '' ? " in {$city}" : '').' or from home: which they would prefer.',
                'Only if they choose home: '.$homeKit,
            ],
            default => $city !== '' ? ["The job is in {$city} — whether working there suits them."] : [],
        };
    }

    /**
     * The interview questions, word for word, by how the job interviews.
     *
     * In person: whether they can come, then which day and time suits them.
     * Phone or video: which day and time suits them for the call. Either: how
     * they would rather interview first, then the questions for that choice.
     * The time is only their preference; the employer confirms it, and the
     * script says so in the goodbye.
     *
     * @return list<string>
     */
    private static function interviewQuestions(JobListing $job, bool $hindi): array
    {
        $city = trim((string) $job->city);
        $mode = $job->interview_mode;

        if ($hindi) {
            $whenSite = '"आपको interview के लिए कौन सा दिन और कितने बजे आना ठीक रहेगा?" (Only if they said they can come. Take whatever they say — "कल सुबह", "Monday ko dopahar me" — and move on. If they leave it to the employer, that is fine.)';
            $whenRemote = '"उस call के लिए आपको कौन सा दिन और कितने बजे ठीक रहेगा?" (Take whatever they say and move on. If they leave it to the employer, that is fine.)';

            // Right after "this work is in Kanpur, can you come there?", naming
            // the city again sounds read off a form.
            $canCome = $job->work_mode === JobListing::WORK_ON_SITE && $city !== ''
                ? '"Selection होने पर interview के लिए भी वहीं आना होगा। क्या आप interview के लिए आ पाएँगे?"'
                : ($city !== ''
                    ? "\"अगर आपका selection होता है, तो interview के लिए {$city} में employer की जगह पर आना होगा। क्या आप interview के लिए वहाँ आ पाएँगे?\""
                    : '"अगर आपका selection होता है, तो interview के लिए employer की जगह पर आना होगा। क्या आप interview के लिए वहाँ आ पाएँगे?"');

            return match ($mode) {
                JobListing::INTERVIEW_REMOTE => [
                    '"अगर आपका selection होता है, तो interview phone या video call पर होगा, आपको कहीं आना नहीं पड़ेगा। '.mb_substr($whenRemote, 1),
                ],
                JobListing::INTERVIEW_BOTH => [
                    ($city !== ''
                        ? "\"अगर आपका selection होता है, तो interview आप {$city} में employer की जगह पर आकर दे सकते हैं, या phone या video call पर।"
                        : '"अगर आपका selection होता है, तो interview आप employer की जगह पर आकर दे सकते हैं, या phone या video call पर।')
                        .' आपको कैसे ठीक रहेगा?"',
                    'Only if they choose to come in person: '.$canCome.' Then: '.$whenSite,
                    'Only if they choose phone or video: '.$whenRemote,
                ],
                default => [$canCome, $whenSite],
            };
        }

        $whereSite = 'in person at the employer\'s place'.($city !== '' ? " in {$city}" : '');

        return match ($mode) {
            JobListing::INTERVIEW_REMOTE => [
                'The interview is on a phone or video call, so they need not travel: which day and time would suit them for that call. Take whatever they say; leaving it to the employer is fine.',
            ],
            JobListing::INTERVIEW_BOTH => [
                "The interview can be {$whereSite} or on a phone or video call: which they would prefer.",
                'Only if they choose in person: whether they could come for it, and then which day and time would suit them.',
                'Only if they choose phone or video: which day and time would suit them for the call.',
            ],
            default => [
                "The interview is {$whereSite}: whether they could come for it.",
                'Only if they can come: which day and time would suit them. Take whatever they say; leaving it to the employer is fine.',
            ],
        };
    }
}
