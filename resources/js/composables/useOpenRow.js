import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useEventQuery } from './useEventQuery.js';
import { useFiguresRequest } from './useFiguresRequest.js';
import { useHandover } from './useKept.js';

/**
 * Opens one row of an event page at a time, and closes it. Which one is in the query string, and what it shows arrives
 * after the page.
 *
 * @param {{query: {open: string|null}, period: Object|string, opened?: {id: string}|null}} props of the page
 */
export function useOpenRow(props) {
    const eventQuery = useEventQuery();
    // What was clicked, until the answer is there: null for closing the row, undefined for nothing.
    const clicked = ref();
    const open = computed(() => (clicked.value === undefined ? props.query.open : clicked.value));

    // An answer that is still awaited when the request ends will not come, whatever an earlier one said.
    const hasFailed = useFiguresRequest(
        'opened',
        () => open.value !== null && (clicked.value !== undefined || (props.opened !== null && props.opened?.id !== open.value)),
    );

    // { opened, period } of the same row before the page changed to another period.
    const before = useHandover('opened', () => {
        const { opened, period } = openRow.value;

        return opened ? { opened, period } : null;
    });

    const openRow = computed(() => {
        const isOfThisRow = clicked.value === undefined && (props.opened === null || props.opened?.id === open.value);
        const opened = isOfThisRow ? props.opened : undefined;
        const isWaiting = opened === undefined && clicked.value === undefined && !hasFailed.value;
        const isOld = isWaiting && before.value !== null && before.value.opened.id === open.value;

        return { hasFailed: hasFailed.value, isOld, opened, period: props.period, ...(isOld ? before.value : {}) };
    });

    const forgetClick = () => (clicked.value = undefined);

    // For going back. The answer to a click may leave it as it is: Inertia keeps the old object when the new one is equal.
    watch(() => props.query, forgetClick);

    function show(id) {
        clicked.value = id;
        before.value = null;
        hasFailed.value = false;
        eventQuery.open(id, { onSuccess: forgetClick });
    }

    // Escape in the table, or where nothing has the focus, as after a click on a row. Elsewhere it is for a menu or the search.
    function closeOnEscape({ key, target }) {
        if (key === 'Escape' && open.value !== null && (target === document.body || target.closest?.('table'))) {
            // What has the focus may be in what closes. Only one row is open.
            document.querySelector('table [aria-expanded="true"]')?.focus();
            show(null);
        }
    }

    onMounted(() => document.addEventListener('keydown', closeOnEscape));
    onBeforeUnmount(() => document.removeEventListener('keydown', closeOnEscape));

    return {
        isOpen: (id) => id === open.value,
        /**
         * What it shows, as the props of AppOpenedGroup: `opened` is undefined while it loads, and null when it is
         * unavailable. `isOld` says that it is what the row showed for the period before, and then so is `period`.
         */
        openRow,
        toggle: (id) => show(id === open.value ? null : id),
        retry: () => show(open.value),
        /** what "Try again" of the whole page has to ask for as well */
        alsoAsk: computed(() => (open.value === null ? [] : ['opened'])),
    };
}
