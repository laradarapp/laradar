import { onScopeDispose, ref, watch } from 'vue';

/** In milliseconds. Figures mostly arrive sooner, and what is shown for a moment only flickers. */
export const LOADING_DELAY = 150;

/**
 * Whether something has been loading for so long that the page has to say so.
 *
 * @param {() => boolean} isLoading
 * @returns {import('vue').Ref<boolean>}
 */
export function useDelayed(isLoading) {
    const isLate = ref(false);
    let timer;

    watch(
        isLoading,
        (isWaiting) => {
            clearTimeout(timer);
            isLate.value = false;

            if (isWaiting) {
                timer = setTimeout(() => (isLate.value = true), LOADING_DELAY);
            }
        },
        // Or the spinner would be drawn once more beside what has just arrived.
        { immediate: true, flush: 'sync' },
    );
    onScopeDispose(() => clearTimeout(timer));

    return isLate;
}
