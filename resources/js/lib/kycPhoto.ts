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

export const photoWrong = (check: PhotoCheck | null) => check !== null && ['wrong_number', 'wrong_document', 'unreadable', 'locked'].includes(check);

export const photoTone = (check: PhotoCheck | null) =>
    photoWrong(check)
        ? 'bg-rose-500/10 text-rose-700 dark:text-rose-300'
        : check === 'ok'
          ? 'bg-emerald-500/10 text-emerald-800 dark:text-emerald-300'
          : 'bg-muted text-muted-foreground';
