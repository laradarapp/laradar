import { computed, ref, watch } from 'vue';
import { useEventQuery } from './useEventQuery.js';
import { useFiguresRequest } from './useFiguresRequest.js';

/**
 * Opens one row of an event page at a time, and closes it. Which one is in the query string, and what it shows arrives
 * after the page.
 *
 * @param {{query: {open: string|null}, opened?: {id: string}|null}} props of the page
 */
export function useOpenRow(props) {
    const eventQuery = useEventQuery();
    // What was clicked, until the answer is there: null for closing the row, undefined for nothing.
    const clicked = ref();
    const open = computed(() => (clicked.value === undefined ? props.query.open : clicked.value));

    const hasFailed = useFiguresRequest('opened', () => open.value !== null && props.opened !== null && props.opened?.id !== open.value);

    watch(
        () => props.query,
        () => (clicked.value = undefined),
    );

    function show(id) {
        clicked.value = id;
        hasFailed.value = false;
        eventQuery.open(id);
    }

    return {
        hasFailed,
        isOpen: (id) => id === open.value,
        /** undefined while it loads, and null when it is unavailable */
        opened: computed(() => {
            const isOfThisRow = clicked.value === undefined && (props.opened === null || props.opened?.id === open.value);

            return isOfThisRow ? props.opened : undefined;
        }),
        toggle: (id) => show(id === open.value ? null : id),
        retry: () => show(open.value),
    };
}
