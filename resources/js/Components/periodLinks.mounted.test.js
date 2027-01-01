// @vitest-environment mounted
import { h, nextTick, reactive } from 'vue';
import { http, router } from '@inertiajs/vue3';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { mount } from '../testing/mount.js';
import AppPeriodSelector from './AppPeriodSelector.vue';
import AppTable from './AppTable.vue';

// Inertia's own client, with just enough of a browser for it: what is tested depends on the order in which its visits begin,
// interrupt each other and end.
vi.hoisted(() => {
    const element = () => ({ style: {}, querySelectorAll: () => [], setAttribute() {}, appendChild() {}, prepend() {} });
    const history = { state: null, replaceState: (state) => (history.state = state), pushState: (state) => (history.state = state) };

    globalThis.document = Object.assign(new EventTarget(), {
        head: element(),
        body: element(),
        querySelectorAll: () => [],
        getElementById: () => null,
        createElement: element,
    });
    globalThis.window = Object.assign(new EventTarget(), {
        location: new URL('http://laradar.test/environments/1/logs?period=7D'),
        history,
        navigator: { userAgent: '' },
        sessionStorage: { getItem: () => null, setItem() {}, removeItem() {}, clear() {} },
        requestAnimationFrame: (callback) => setTimeout(callback),
        setTimeout,
        clearTimeout,
        scrollTo() {},
    });
});

const current = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', async (original) => {
    const inertia = await original();

    return {
        ...inertia,
        Link: (props, { slots }) => h('a', { ...props, onClick: () => inertia.router.visit(props.href) }, slots.default?.()),
        usePage: () => reactive(current),
    };
});

const address = '/environments/1/logs?period=7D';
const pageAt = (url) => ({ component: 'Events/Logs', url, version: 'same', props: {} });

// Every request, oldest first, each with what answers it.
let requests, mounted;

http.setClient({
    request: ({ url }) => new Promise((resolve) => requests.push({ url: url.replace(/^http:\/\/[^/]*/, ''), resolve })),
});
router.init({
    initialPage: pageAt(address),
    resolveComponent: () => ({}),
    swapComponent: async ({ page }) => {
        reactive(current).url = page.url;
    },
});

/** Until every promise and timer of the client has run. */
async function settle() {
    for (let i = 0; i < 5; i++) {
        await new Promise((resolve) => setTimeout(resolve));
    }
    await nextTick();
}

const table = {
    render: () =>
        h(
            AppTable,
            {
                columns: [{ key: 'message', label: 'Message', sortable: true }],
                rows: [],
                rowKey: 'message',
                empty: 'None',
                query: { search: '', sort: 'time', descending: true },
                paging: { total: 0, page: 1, per_page: 50 },
                noun: ['line', 'lines'],
                searchLabel: 'Search messages',
            },
            { filter: ({ filter }) => h('button', { id: 'level', onClick: () => filter({ level: 'error' }) }) },
        ),
};

const choosePeriod = (period) => mounted.all('a').find(({ props }) => props.title === `Last ${period}`).props.onClick();
const type = (value) => mounted.all('input')[0].props.onInput({ target: { value } });
const sort = () => mounted.all('th')[0].children.find(({ type }) => type === 'button').props.onClick();
const chooseLevel = () => mounted.all('button').find(({ props }) => props.id === 'level').props.onClick();
const pause = () => new Promise((resolve) => setTimeout(resolve, 320));
const asked = () => requests.map(({ url }) => Object.fromEntries(new URL(url, 'http://laradar.test').searchParams));

async function answer() {
    const { url, resolve } = requests.at(-1);
    resolve({ status: 200, headers: { 'x-inertia': 'true' }, data: pageAt(url) });
    await settle();
}

beforeEach(async () => {
    requests = [];
    current.url = address;
    mounted = mount({ render: () => [h(AppPeriodSelector, { periods: ['1H', '24H', '7D'], current: '7D' }), h(table)] });
    await settle();
});

afterEach(async () => {
    if (requests.length > 0) {
        await answer();
    }
    mounted.unmount();
});

it.each([
    ['a search that is loading', async () => (type('new'), await pause()), { search: 'new' }],
    ['a search that is being typed', () => type('new'), { search: 'new' }],
    ['an order', () => sort(), { sort: 'message', direction: 'asc' }],
    ['a level', () => chooseLevel(), { level: 'error' }],
])('leads to the last period that was clicked with %s before the first', async (_, change, expected) => {
    await change();
    await settle();
    for (const period of ['24 hours', 'hour', '24 hours']) {
        choosePeriod(period);
        await settle();
    }

    expect(asked().slice(-3)).toEqual([
        { period: '24H', ...expected },
        { period: '1H', ...expected },
        { period: '24H', ...expected },
    ]);
});

it('takes along what was changed before and during the visit to the first', async () => {
    type('new');
    await settle();
    choosePeriod('24 hours');
    await settle();
    chooseLevel();
    await settle();
    sort();
    await settle();
    choosePeriod('hour');
    await settle();

    expect(asked()).toEqual([
        { period: '24H', search: 'new' },
        { period: '7D', search: 'new', level: 'error' },
        { period: '7D', search: 'new', level: 'error', sort: 'message', direction: 'asc' },
        { period: '1H', search: 'new', level: 'error', sort: 'message', direction: 'asc' },
    ]);
});

it.each([
    ['another page', '/environments/1/queries?period=24H'],
    // It failed on the way, so the page is still the one before.
    ['the same page', address],
])('takes nothing along once the visit has ended on %s', async (_, url) => {
    type('new');
    await settle();
    choosePeriod('24 hours');
    await settle();
    requests.at(-1).resolve({ status: 200, headers: { 'x-inertia': 'true' }, data: pageAt(url) });
    await settle();
    choosePeriod('hour');
    await settle();

    expect(asked().at(-1)).toEqual({ period: '1H' });
});
