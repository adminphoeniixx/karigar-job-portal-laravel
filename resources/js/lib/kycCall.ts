// The AI's KYC calls in words and colours, for the calls page and the popup on the lists.

export interface CallRow {
    id: number;
    status: string;
    outcome: string | null;
    kyc_state: 'not_started' | 'rejected';
    source: 'auto' | 'admin' | 'retry';
    requested_by: string | null;
    attempt: number;
    language: string;
    summary: string | null;
    transcript: string | null;
    recording_url: string | null;
    response: 'positive' | 'neutral' | 'negative' | null;
    problems: string[];
    failure_reason: string | null;
    duration_seconds: number | null;
    scheduled_at: string | null;
    started_at: string | null;
    ended_at: string | null;
    can_cancel: boolean;
    created_at: string | null;
    user: { id: number; name: string; phone: string | null; role: string } | null;
}

export const outcomeLabel: Record<string, string> = {
    will_verify: 'Will verify',
    needs_help: 'Needs help',
    not_interested: 'Not interested',
    callback_later: 'Call back later',
    unclear: 'Unclear',
    wrong_number: 'Wrong number',
};

export const statusLabel: Record<string, string> = {
    scheduled: 'Booked',
    queued: 'Queued',
    dialing: 'Ringing',
    in_progress: 'On the line',
    completed: 'Picked up',
    no_answer: 'No answer',
    busy: 'Busy',
    failed: 'Failed',
    cancelled: 'Cancelled',
};

const failureLabel: Record<string, string> = {
    cancelled_by_admin: 'Cancelled by an admin',
    account_gone: 'Account was deleted',
    opted_out: 'Karigar turned AI calls off',
    worker_unavailable: 'Karigar is not available for work',
    nothing_to_explain: 'Verified or under review by now',
    no_phone: 'No phone number',
    already_calling: 'Another call was already booked',
    dial_failed: 'The voice server did not answer, so the phone never rang',
    no_report: 'The voice server sent no result for this call',
    no_answer: 'Nobody picked up, or the phone was off',
    answer_timeout: 'Nobody picked up',
    voicemail: 'An answering machine (voicemail) picked up, so we hung up',
    busy: 'On another call',
    declined: 'They cut the call',
    empty_transcript: 'Picked up, but no talk was recorded (the AI may have had no voice)',
};

export const pill = (call: CallRow) => {
    if (call.outcome === 'will_verify') {
return 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-300';
}

    if (call.outcome === 'needs_help') {
return 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-300';
}

    if (['failed', 'cancelled', 'no_answer', 'busy'].includes(call.status) || call.outcome === 'not_interested') {
return 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300';
}

    return 'bg-muted text-muted-foreground ring-border';
};

export const callText = (call: CallRow) => {
    if (call.outcome) {
return outcomeLabel[call.outcome] ?? call.outcome;
}

    return statusLabel[call.status] ?? call.status;
};

export const responseLook = {
    positive: { label: 'Positive', class: 'bg-emerald-500/10 text-emerald-700 ring-emerald-500/20 dark:text-emerald-300' },
    neutral: { label: 'Neutral', class: 'bg-amber-500/10 text-amber-700 ring-amber-500/20 dark:text-amber-300' },
    negative: { label: 'Negative', class: 'bg-rose-500/10 text-rose-600 ring-rose-500/20 dark:text-rose-300' },
} as const;

export const minutes = (s: number | null) => (s === null ? '' : s < 60 ? `${s}s` : `${Math.floor(s / 60)}m ${s % 60}s`);

export const sourceText = (c: CallRow) => {
    // A call that never reached the line was only booked.
    if (c.source === 'admin') {
return `${c.started_at ? 'Rung' : 'Booked'} by ${c.requested_by ?? 'an admin'}`;
}

    if (c.source === 'retry') {
return `Try ${c.attempt} (retry)`;
}

    return c.attempt > 1 ? `Try ${c.attempt}` : 'Automatic';
};

// The phone network's own words for a call it did not put through.
const networkLabel: [RegExp, string][] = [
    [/timed? ?-?out|temporar(il)?y unavailable/i, 'No answer: not picked up, switched off or out of coverage'],
    [/service unavailable|server internal|bad gateway/i, 'The phone network did not put the call through, so the phone may not have rung. This is a line problem, not something the person did'],
    [/not found|does not exist|gone|address incomplete/i, 'This number looks wrong or is not in service'],
    [/forbidden|not acceptable|payment required/i, 'The phone company refused the call. Check the calling account'],
    [/^agent_error/i, 'The AI voice stopped working during the call'],
];

/** Why a call did not go through, in words an admin can act on. */
export const whyText = (reason: string): string =>
    failureLabel[reason] ?? networkLabel.find(([said]) => said.test(reason))?.[1] ?? `The call did not go through (${reason.replaceAll('_', ' ')})`;
