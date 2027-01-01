import { onScopeDispose, ref } from 'vue';
import { router } from '@inertiajs/vue3';

/**
 * Whether a prop that the page has is being asked for again, as when its table is sorted.
 *
 * @param {string} prop
 * @returns {import('vue').Ref<boolean>}
 */
export function useIsAsked(prop) {
    const isAsked = ref(false);
    let last;

    const stopListening = [
        router.on('start', ({ detail: { visit } }) => {
            if (visit.only.includes(prop)) {
                last = visit.id;
                isAsked.value = true;
            }
        }),
        router.on('finish', ({ detail: { visit } }) => {
            // One that was interrupted ends after the next has begun.
            if (visit.only.includes(prop) && visit.id === last) {
                isAsked.value = false;
            }
        }),
    ];
    onScopeDispose(() => stopListening.forEach((stop) => stop()));

    return isAsked;
}
