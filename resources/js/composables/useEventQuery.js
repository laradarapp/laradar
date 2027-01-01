import { nextTick, onScopeDispose, ref, shallowRef } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { changeQuery } from '@/composables/changeQuery.js';

const TYPING_PAUSE = 300;

/**
 * The search that was typed but not yet made, as a change of the query string, for every link that a click in the
 * meantime may follow.
 */
export const typed = ref({});

/**
 * The visit that is still loading, as { url, only, replace }. The address of the page changes only with its answer, and
 * the next visit interrupts it, so that one has to ask for the same and more. All tables of a page share it, and the links
 * to another period follow it.
 */
const pending = shallowRef(null);

/** The first page of every list, as a change of the query string: the page of one user has two of them. */
const firstPages = { page: null, exceptions_page: null };

/**
 * Where a link to another period leads: to the same view, with every change that is still typed or loading. Only the open row
 * is that of the page, as if nothing were loading.
 *
 * @param {string} url of the page
 * @param {string} period
 */
export function periodHref(url, period) {
    const open = new URLSearchParams(url.split('?')[1]).get('open');

    return changeQuery(pending.value?.url ?? url, { ...typed.value, ...firstPages, open, period });
}

/**
 * Calls back when a visit has ended and the page shows what it brought, for a control that shows a choice before its answer
 * arrives. A visit that fails changes nothing, so the choice then has to go back to what the page shows. It may be a later
 * visit that took the choice along. The figures load in visits of their own, which are asynchronous.
 *
 * @param {() => void} callback
 */
export function onVisitEnd(callback) {
    onScopeDispose(
        router.on('finish', async ({ detail: { visit } }) => {
            if (!visit.async && !visit.interrupted) {
                await nextTick();
                callback();
            }
        }),
    );
}

/**
 * Searches, filters, sorts and pages the table of an event page, and opens a row of it. Each writes to the query string, so
 * that the view can be shared, and loads only what it changes.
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
        const url = changeQuery(pending.value?.url ?? page.url, { [pageParameter]: null, open: null, ...typed.value, ...changes });
        // The row that was about to open closes again with any other change.
        const unanswered = (pending.value?.only ?? []).filter((name) => name !== 'opened' || changes.open);
        const current = {
            url,
            only: [...new Set([...(options.only ?? [prop, 'query']), ...unanswered])],
            // A change that "back" would undo keeps its place in the history.
            replace: options.replace === true && pending.value?.replace !== false,
        };
        forget();
        pending.value = current;

        router.get(url, {}, {
            preserveState: true,
            preserveScroll: true,
            ...options,
            only: current.only,
            replace: current.replace,
            onFinish() {
                // One that was interrupted ends after the next has begun.
                if (pending.value === current) {
                    pending.value = null;
                }
            },
        });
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
            const number = new URLSearchParams((pending.value?.url ?? page.url).split('?')[1]).get(pageParameter);

            // A search that still waits is made along with it, or the address and the table would disagree.
            visit(
                { open: id, [pageParameter]: isSearching ? null : number },
                { only: [...(isSearching ? [prop] : []), 'opened', 'query'], ...options },
            );
        },
    };
}
