import { nextTick, onScopeDispose, ref } from 'vue';
import { router } from '@inertiajs/vue3';

/**
 * Watches the requests for figures that arrive after their page. Such a request can also end without them, when the
 * network or the server fails.
 *
 * @param {string} prop one that every request for these figures asks for
 * @param {() => boolean} isMissing whether they have not arrived
 * @returns {import('vue').Ref<boolean>} whether the last request ended without them
 */
export function useFiguresRequest(prop, isMissing) {
    const hasFailed = ref(false);

    const stopListening = [
        router.on('finish', async ({ detail: { visit } }) => {
            if (visit.only.includes(prop) && !visit.cancelled && !visit.interrupted) {
                await nextTick();
                hasFailed.value = isMissing();
            }
        }),
        // Instead of Inertia's window with the server's error page, which would cover this one. Only for the figures: when
        // a link fails in the meantime, that window is all there is to see. The first request for them is Inertia's own,
        // so this is the one place to reach it.
        router.on('start', ({ detail: { visit } }) => {
            if (visit.only.includes(prop)) {
                visit.onHttpException = () => false;
            }
        }),
    ];
    onScopeDispose(() => stopListening.forEach((stop) => stop()));

    return hasFailed;
}
