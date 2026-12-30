import { onScopeDispose } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { changeQuery } from '@/composables/changeQuery.js';

const TYPING_PAUSE = 300;

/**
 * Searches, sorts and pages the table of an event page. Each writes to the query string, so that the view can be shared,
 * and loads only the table again.
 */
export function useEventQuery() {
    const page = usePage();
    let timer;
    // A text that was typed but not yet searched for, which a click in the meantime must not lose.
    let typed = {};

    function visit(changes, options = {}) {
        clearTimeout(timer);
        const url = changeQuery(page.url, { page: null, ...typed, ...changes });
        typed = {};

        router.get(url, {}, { only: ['table', 'query'], preserveState: true, preserveScroll: true, ...options });
    }

    onScopeDispose(() => clearTimeout(timer));

    return {
        search(text) {
            clearTimeout(timer);
            typed = { search: text };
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
