// Every date on the admin pages, in Indian time and in one shape: "26 Dec 2026, 04:13 AM".
// It is the shape the server prints ("d M Y, h:i A"), so a list never mixes two.

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

const indian = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Kolkata',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
});

const split = (iso: string) => {
    const part = Object.fromEntries(indian.formatToParts(new Date(iso)).map((p) => [p.type, p.value]));
    const hour = Number(part.hour);

    return {
        day: `${part.day} ${MONTHS[Number(part.month) - 1]} ${part.year}`,
        time: `${String(hour % 12 || 12).padStart(2, '0')}:${part.minute} ${hour < 12 ? 'AM' : 'PM'}`,
    };
};

/** "26 Dec 2026" */
export const adminDay = (iso: string | null | undefined, empty = '—') => (iso ? split(iso).day : empty);

/** "26 Dec 2026, 04:13 AM" */
export const adminDateTime = (iso: string | null | undefined, empty = '—') => {
    if (!iso) {
        return empty;
    }

    const { day, time } = split(iso);

    return `${day}, ${time}`;
};

/** An Indian calendar day as "2026-12-26", today or a number of days from today. */
export const indianDay = (offset = 0) => indian.format(new Date(Date.now() + offset * 86_400_000)).slice(0, 10);
