import { onScopeDispose, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { changeQuery } from '@/composables/changeQuery.js';

const TYPING_PAUSE = 300;

/**
 * The search that was typed but not yet made, as a change of the query string, for every link that a click in the
 * meantime may follow.
 */
export const typed = ref({});

/**
 * Searches, sorts and pages the table of an event page. Each writes to the query string, so that the view can be shared,
 * and loads only the table again.
 */
export function useEventQuery() {
    const page = usePage();
    let timer;

    function forget() {
        clearTimeout(timer);
        typed.value = {};
    }

    function visit(changes, options = {}) {
        const url = changeQuery(page.url, { page: null, ...typed.value, ...changes });
        forget();

        router.get(url, {}, { only: ['table', 'query'], preserveState: true, preserveScroll: true, ...options });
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
        goTo(number) {
            visit({ page: number === 1 ? null : number });
        },
    };
}
