import { computed, onScopeDispose, shallowRef, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useFiguresRequest } from '@/composables/useFiguresRequest.js';

// What the page that is being replaced has shown, for the one that takes its place in the same moment.
const left = new Map();

/**
 * Hands something over from a page to the next one at the same address, whatever the query string: Inertia replaces the
 * component with every visit to another period. The address names the environment, the page and the group, so nothing ever
 * appears on a page that it does not belong to, nor after another page in between.
 *
 * @template T
 * @param {string} name of what is handed over
 * @param {() => T|null} leave what the next page gets, asked when this one ends
 * @returns {import('vue').ShallowRef<T|null>} what this page got
 */
export function useHandover(name, leave) {
    const page = usePage();
    const addressOf = () => page.url.split('?')[0];
    const key = `${addressOf()} ${name}`;
    const received = shallowRef(left.get(key) ?? null);
    let isElsewhere = false;

    // Inertia gives the same component to another address when it cannot use an entry of the browser's history, such as one
    // that an older version made. What belongs to this address ends before the props of the other one are drawn. An ordinary
    // visit to another address comes here too, just before the component goes.
    watch(
        addressOf,
        () => {
            isElsewhere = true;
            received.value = null;
        },
        { flush: 'sync' },
    );

    onScopeDispose(() => {
        const value = isElsewhere ? null : leave();

        if (value) {
            left.set(key, value);
            // By then the next page is there, because Vue replaces one with the other at once.
            queueMicrotask(() => left.clear());
        }
    });

    return received;
}

/**
 * Keeps the figures that the same page showed for another period until the new ones arrive. Once their request has failed, or
 * there is nobody to ask, the old ones are gone for good.
 *
 * @param {Object} props of the page
 * @param {string[]} names of those that arrive together after the page. Every request for them asks for the first
 */
export function useKept(props, names = ['summary', 'chart', 'table']) {
    const hasFailed = useFiguresRequest(names[0], () => names.some((name) => props[name] === undefined));
    const received = useHandover(names.join(), () => (names.every((name) => props[name]) ? { ...props } : kept.value));

    const kept = computed(() => {
        const values = names.map((name) => props[name]);

        return values.includes(undefined) && !values.includes(null) && !hasFailed.value ? received.value : null;
    });

    return {
        hasFailed,
        /** the earlier props while they are shown, with the period and the query that they belong to, otherwise null */
        kept,
        /** the props to draw the figures from: all of them are of one answer */
        shown: computed(() => kept.value ?? props),
    };
}
