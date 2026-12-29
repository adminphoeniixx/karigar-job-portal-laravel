import { nextTick } from 'vue';
import { toast } from 'vue-sonner';

/**
 * For a long form's onError: the refused field can be far above the one just
 * changed (a missing legal name, seen from the address), and the save then
 * looks like it did nothing. Says what is wrong and goes to it.
 */
export function showFormErrors(errors: Record<string, string>): void {
    const message = Object.values(errors)[0];

    if (message) toast.error(message);

    nextTick(() =>
        [...document.querySelectorAll<HTMLElement>('[data-input-error]')]
            .find((el) => el.offsetParent !== null)
            ?.scrollIntoView({ behavior: 'smooth', block: 'center' }),
    );
}
