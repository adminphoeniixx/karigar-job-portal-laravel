// What our own server read off a KYC photo (App\Services\Kyc\DocumentPhotoCheck).
export type PhotoCheck = 'queued' | 'ok' | 'number_unread' | 'wrong_number' | 'wrong_document' | 'unreadable' | 'locked' | 'error';

export const photoText: Record<PhotoCheck, string> = {
    queued: 'Photo: waiting to be checked',
    ok: 'Photo: right document, number matches',
    number_unread: 'Photo: readable, compare the number yourself',
    wrong_number: 'Photo: shows a different number',
    wrong_document: 'Photo: this is another document',
    unreadable: 'Photo: not this document, or too blurred',
    locked: 'PDF is locked with a password',
    error: 'Photo could not be checked',
};

// Why the photo alone did not approve the karigar, or that it did.
export type PhotoVerdict = 'approved' | 'clear' | 'no_number' | 'not_a_card' | 'name_differs' | 'used_by_another' | 'under_18';

export const verdictText: Record<PhotoVerdict, string> = {
    approved: 'Approved from this photo',
    clear: 'Card, number, name and age are clear',
    no_number: 'For you: the full number is not readable',
    not_a_card: 'For you: card or date of birth not readable',
    name_differs: 'For you: the name on the card does not match, or is not readable',
    used_by_another: 'For you: this Aadhaar is on another account too',
    under_18: 'For you: the card says under 18',
};

export const verdictTone = (verdict: PhotoVerdict) =>
    verdict === 'approved' || verdict === 'clear'
        ? 'bg-emerald-500/10 text-emerald-800 dark:text-emerald-300'
        : verdict === 'used_by_another' || verdict === 'under_18'
          ? 'bg-rose-500/10 text-rose-700 dark:text-rose-300'
          : 'bg-amber-500/10 text-amber-800 dark:text-amber-300';

export const photoWrong = (check: PhotoCheck | null) => check !== null && ['wrong_number', 'wrong_document', 'unreadable', 'locked'].includes(check);

export const photoTone = (check: PhotoCheck | null) =>
    photoWrong(check)
        ? 'bg-rose-500/10 text-rose-700 dark:text-rose-300'
        : check === 'ok'
          ? 'bg-emerald-500/10 text-emerald-800 dark:text-emerald-300'
          : 'bg-muted text-muted-foreground';
