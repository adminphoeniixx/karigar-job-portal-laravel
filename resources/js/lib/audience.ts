// Who a push or an email sent by hand goes to (App\Support\BroadcastAudience reads it).
export interface Audience {
    role: 'worker' | 'employer';
    // "worker" is one person, karigar or employer.
    audience: 'all' | 'worker' | 'city' | 'category' | 'kyc' | 'unfinished';
    worker_id: number | null;
    city: string;
    category: string;
    kyc: string;
}

export const everyone = (): Audience => ({ role: 'worker', audience: 'all', worker_id: null, city: '', category: '', kyc: '' });

/** False while the person, city, category or KYC state it needs is still to be picked. */
export const isChosen = (a: Audience) =>
    a.audience === 'all' || a.audience === 'unfinished' || Boolean({ worker: a.worker_id, city: a.city, category: a.category, kyc: a.kyc }[a.audience]);
