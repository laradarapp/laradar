import { nextTick } from 'vue';
import { router } from '@inertiajs/vue3';

/**
 * Gives the focus to a page that has taken the place of another, because a browser does that only when it loads one. It goes to
 * the chosen period at the same address, where a link to another period was followed, and otherwise to the heading.
 *
 * A search, another order, and everything else that keeps the page keeps its heading too, and then nothing happens. Nor does it
 * when the focus is on something else than what led here: a field that the new page has chosen itself, or wherever the user went
 * in the meantime.
 */
export function startFocus() {
    const look = () => ({ heading: document.querySelector('h1'), path: window.location.pathname });
    let shown = null;
    let followed = null;

    async function follow() {
        await nextTick();

        const before = shown;
        const cause = followed;
        shown = look();
        followed = null;

        if (!before?.heading || !shown.heading || before.heading === shown.heading) {
            return;
        }

        if (![null, document.body, cause].includes(document.activeElement)) {
            return;
        }

        const period = before.path === shown.path ? document.querySelector('[aria-label="Period"] [aria-current]') : null;

        // Inertia decides where the page is scrolled to.
        (period ?? shown.heading).focus({ preventScroll: true });
    }

    // What arrives after a page is loaded by visits of its own, which are asynchronous.
    router.on('start', ({ detail: { visit } }) => {
        if (!visit.async) {
            shown = look();
            followed = document.activeElement;
        }
    });
    router.on('finish', ({ detail: { visit } }) => {
        if (!visit.async && !visit.interrupted) {
            return follow();
        }
    });
    // Going back is no visit. The first page comes here as well.
    router.on('navigate', ({ detail: { type } }) => {
        if (type !== 'visit') {
            return follow();
        }
    });
}
