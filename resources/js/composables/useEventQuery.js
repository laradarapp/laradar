import { onScopeDispose, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { changeQuery } from '@/composables/changeQuery.js';

const TYPING_PAUSE = 300;

/**
 * The search that was typed but not yet made, as a change of the query string, for every link that a click in the
 * meantime may follow.
 */
export const typed = ref({});

/** The first page of every list, as a change of the query string: the page of one user has two of them. */
export const firstPages = { page: null, exceptions_page: null };

/**
 * Searches, filters, sorts and pages the table of an event page, and opens a row of it. Each writes to the query string, so that the
 * view can be shared, and loads only what it changes.
 *
 * @param {{prop?: string, page?: string}} list the prop that holds the table, and the parameter of its page, where a page has
 *     several tables. The others stay as they are
 */
export function useEventQuery({ prop = 'table', page: pageParameter = 'page' } = {}) {
    const page = usePage();
    let timer;

    function forget() {
        clearTimeout(timer);
        typed.value = {};
    }

    function visit(changes, options = {}) {
        const url = changeQuery(page.url, { [pageParameter]: null, open: null, ...typed.value, ...changes });
        forget();

        router.get(url, {}, { only: [prop, 'query'], preserveState: true, preserveScroll: true, ...options });
    }

    // Or the search would replace a visit that is slower than the pause. The figures load in a visit of their own, which
    // is asynchronous and leaves the page as it is.
    const stopListening = router.on('start', ({ detail: { visit: started } }) => started.async || forget());

    onScopeDispose(() => {
        stopListening();
        forget();
    });

    return {
        search(text) {
            clearTimeout(timer);
            typed.value = { search: text };
            // Replaces the address, or "back" would go through every pause in the typing.
            timer = setTimeout(() => visit({}, { replace: true }), TYPING_PAUSE);
        },
        sort(key, descending) {
            visit({ sort: key, direction: descending ? 'desc' : 'asc' });
        },
        /** @param {Object<string, string|null>} changes of the query string that narrow the table in a way of its own */
        filter(changes) {
            visit(changes);
        },
        goTo(number) {
            visit({ [pageParameter]: number === 1 ? null : number });
        },
        /**
         * @param {string|null} id of the row. The others close, because only one is open; null closes it too. After any
         *     other change the row may not be there any more.
         * @param {{onSuccess?: () => void}} options
         */
        open(id, options = {}) {
            const isSearching = typed.value.search !== undefined;
            const number = new URLSearchParams(page.url.split('?')[1]).get(pageParameter);

            // A search that still waits is made along with it, or the address and the table would disagree.
            visit(
                { open: id, [pageParameter]: isSearching ? null : number },
                { only: [...(isSearching ? [prop] : []), 'opened', 'query'], ...options },
            );
        },
    };
}
