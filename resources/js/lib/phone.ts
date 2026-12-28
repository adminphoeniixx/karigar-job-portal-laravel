import { nextTick, watch } from 'vue';

/**
 * Ten digits, however the number arrives: "+91 98765 43210" or "098765 43210",
 * pasted or filled in by the browser, was cut at ten characters and then
 * refused. The apps do the same (27 Dec 2026).
 */
export function mobileDigits(value: string): string {
    let digits = value.replace(/\D/g, '');

    if (digits.length > 10) {
        digits = digits.replace(/^(0|0?91|0091)(?=\d{10}$)/, '');
    }

    // "91" typed first by hand: cut at ten it would be a stranger's number.
    const codeBeingTyped = digits.length === 11 && digits.startsWith('91');

    return codeBeingTyped ? digits : digits.slice(0, 10);
}

/** Keeps a phone box to those ten digits as it is typed or pasted into. */
export function keepMobileDigits(read: () => string, write: (value: string) => void): void {
    watch(
        read,
        (value) => {
            const digits = mobileDigits(value ?? '');

            if (digits !== value) {
                // Input ignores a second change in the tick it passed one up,
                // and would go on showing what was typed.
                void nextTick(() => write(digits));
            }
        },
        { flush: 'post' },
    );
}
