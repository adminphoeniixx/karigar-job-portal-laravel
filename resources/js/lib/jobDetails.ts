// The job details (2026-11-19, redone 2026-11-22): their values, as the
// server takes them, and the i18n keys that label each one on the job form
// and the job pages. Mirrors App\Support\ReferenceData. Job type and minimum
// education left the job post on 2026-11-22.

export const EXPERIENCE_LEVELS = ['any', 'fresher', 'experienced'] as const;
export const ENGLISH_LEVELS = ['basic', 'good', 'fluent'] as const;
export const REACH = ['nearby', 'city'] as const;
export const FEE_PURPOSES = ['uniform', 'tools', 'security_deposit', 'training', 'exam', 'documentation', 'other'] as const;
export const ASSETS = ['aadhaar', 'pan', 'bank_account', 'smartphone', 'bike', 'driving_licence', 'own_tools', 'certificate'] as const;
export const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'] as const;
export const URGENCIES = ['immediate', 'can_wait'] as const;
export const DEFAULT_WORK_DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

export type ExperienceLevel = (typeof EXPERIENCE_LEVELS)[number];

// The old "none" (no English needed) reads as Basic.
export const englishKey = (level: string) => `jobDetail.english.${level === 'none' ? 'basic' : level}`;
export const feePurposeKey = (purpose: string) => `jobDetail.feePurpose.${purpose}`;
export const assetKey = (asset: string) => `jobDetail.assets.${asset}`;
export const urgencyKey = (urgency: string) => `jobDetail.urgency.${urgency}`;
export const weekdayKey = (day: string) => `jobDetail.days.${day}`;

type Translate = (key: string, named?: Record<string, unknown>) => string;

/** A "must have" item: one of the usual ones by its name, the employer's own as written. */
export const assetLabel = (asset: string, t: Translate): string => ((ASSETS as readonly string[]).includes(asset) ? t(assetKey(asset)) : asset);

/** Days as people say them: "Every day", "Mon–Sat", "Mon, Wed, Fri". */
export const daysLabel = (days: string[] | null | undefined, t: Translate): string | null => {
    const picked = WEEKDAYS.filter((d) => days?.includes(d));
    if (!picked.length) return null;
    if (picked.length === 7) return t('jobDetail.days.everyDay');

    const first = WEEKDAYS.indexOf(picked[0]);
    const last = WEEKDAYS.indexOf(picked[picked.length - 1]);
    if (picked.length >= 3 && last - first === picked.length - 1) {
        return `${t(weekdayKey(picked[0]))}–${t(weekdayKey(picked[picked.length - 1]))}`;
    }

    return picked.map((d) => t(weekdayKey(d))).join(', ');
};

/** "11:00 AM – 4:00 PM" from two "HH:MM" times. */
export const hoursLabel = (start?: string | null, end?: string | null): string | null => {
    if (!start || !end) return null;
    const time = (hm: string) => {
        const [h, m] = hm.split(':').map(Number);
        return `${((h + 11) % 12) + 1}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
    };
    return `${time(start)} – ${time(end)}`;
};

/** Working days in a week, for a weekly total's hours a day (ReferenceData::WORK_DAYS_PER_WEEK). */
export const WORK_DAYS_PER_WEEK = 6;

/** Minutes from one "HH:MM" to the next, past midnight when the end comes earlier, as the server counts. */
export const minutesBetween = (start: string, end: string): number => {
    const [sh, sm] = start.split(':').map(Number);
    const [eh, em] = end.split(':').map(Number);
    const minutes = eh * 60 + em - (sh * 60 + sm);
    return minutes <= 0 ? minutes + 24 * 60 : minutes;
};

/** "18–40", "18+", "up to 40", or null. */
export const ageRange = (min?: number | string | null, max?: number | string | null): string | null => {
    const lo = min === '' || min === null || min === undefined ? null : Number(min);
    const hi = max === '' || max === null || max === undefined ? null : Number(max);
    if (lo !== null && hi !== null) return `${lo}–${hi}`;
    if (lo !== null) return `${lo}+`;
    if (hi !== null) return `≤ ${hi}`;
    return null;
};

/** any | fresher | experienced, read from the experience range as the server does. */
export const experienceLevelOf = (min: number | string | null | undefined, max: number | string | null | undefined): ExperienceLevel => {
    const lo = min === '' || min === null || min === undefined ? null : Number(min);
    const hi = max === '' || max === null || max === undefined ? null : Number(max);
    if (lo === null && hi === null) return 'any';
    if (lo === 0 && hi === 0) return 'fresher';
    return 'experienced';
};

/**
 * The bonus line under the pay, as the app shows it: "Bonus ₹1,000 – ₹3,000 a
 * month · Overtime" when a minimum is set, else "Bonus up to ₹3,000 a month".
 */
export const bonusLabel = (
    min: number | string | null | undefined,
    max: number | string | null | undefined,
    type: string | null | undefined,
    t: Translate,
): string | null => {
    const upper = Number(max);

    if (!max || !(upper > 0)) {
        return null;
    }

    const rupee = (v: number) => `₹${v.toLocaleString('en-IN', { maximumFractionDigits: 2 })}`;
    const lower = Number(min);
    // Named by what it is paid for ("Overtime"), never "Bonus" (17 Dec QA).
    const kind = type?.trim() || t('jobDetail.extraPay');

    return min && lower > 0 && lower <= upper
        ? t('jobDetail.bonusRangeLine', { kind, amount: lower === upper ? rupee(upper) : `${rupee(lower)} – ${rupee(upper)}` })
        : t('jobDetail.bonusLine', { kind, amount: rupee(upper) });
};

/** Who takes a fee: one of the usual ones by its name, else as written. */
export const FEE_RECEIVERS = ['employer', 'contractor', 'consultancy', 'other'] as const;
