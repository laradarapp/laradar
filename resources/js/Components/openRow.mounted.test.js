// @vitest-environment mounted
import { nextTick, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '../testing/mount.js';
import Requests from '../Pages/Events/Requests.vue';

const listeners = vi.hoisted(() => ({}));
const page = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: {
        on(name, listener) {
            (listeners[name] ??= new Set()).add(listener);

            return () => listeners[name].delete(listener);
        },
        get: vi.fn(),
        visit: vi.fn(),
    },
    usePage: () => page,
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

const rowOf = (id, route) => ({ id, method: 'GET', route, success: 1, client_errors: 0, server_errors: 0, total: 1, average: 1, p95: 1 });
const openedOf = (id, total) => ({ id, chart: { starts: [], series: {} }, rows: [], total });

let props, mounted;

async function open(query = {}, rest = {}) {
    Object.assign(page, { url: '/environments/abc/requests?period=7D&page=2', props: { environment: { uuid: 'abc' } } });
    props = reactive({
        period: { value: '7D', width: 21_600, now: 1_798_600_000 },
        periods: ['7D'],
        query: { search: '', sort: 'total', descending: true, open: null, ...query },
        summary: { events: 2, previous: 0, client_errors: 0, server_errors: 0, average: 1, slowest: 1, p95: 1, p99: 1 },
        chart: { starts: [], series: {} },
        table: { rows: [rowOf('a1', '/a'), rowOf('b2', '/b')], total: 27, page: 2, per_page: 25 },
        ...rest,
    });
    mounted = mount(Requests, props);
    await nextTick();
}

/** Clicks as a browser does: on the element, and then on each that holds it. */
async function click(element) {
    for (let each = element; each; each = each.parent) {
        each.props.onClick?.();
    }
    await nextTick();
}

const chevron = (route) => mounted.all('button').find((button) => button.props['aria-label']?.endsWith(route));
const line = (route) => chevron(route).parent.parent;
const openRows = () => ['/a', '/b'].filter((route) => chevron(route).props['aria-expanded'] === true);
const visits = () => router.get.mock.calls.map(([url, , { only }]) => [url, only]);

/** What Inertia does when the answer to the last visit arrives. It keeps the object of a prop that is equal to the old one. */
async function answer(changes) {
    for (const [name, value] of Object.entries({ ...changes, query: { ...props.query, ...changes.query } })) {
        if (JSON.stringify(value) !== JSON.stringify(props[name])) {
            props[name] = value;
        }
    }

    router.get.mock.lastCall[2].onSuccess();
    await finish();
}

async function finish() {
    for (const listener of listeners.finish) {
        await listener({ detail: { visit: { only: ['opened', 'query'] } } });
    }
    await nextTick();
}

const tryAgain = () => click(mounted.all('button').find(({ children }) => children.some(({ text }) => text.includes('Try again'))));

beforeEach(() => {
    router.get.mockClear();
    router.visit.mockClear();
});

it('opens a row at once, with one visit, and closes it with a second click', async () => {
    await open();
    expect(openRows()).toEqual([]);

    await click(line('/a').children[1]);
    expect(openRows()).toEqual(['/a']);
    expect(mounted.text()).toContain('Loading');
    expect(visits()).toEqual([['/environments/abc/requests?period=7D&page=2&open=a1', ['opened', 'query']]]);

    await answer({ query: { open: 'a1' }, opened: openedOf('a1', 40_110) });
    expect(mounted.text()).toContain('GET /a over the last 7 days').not.toContain('Loading');

    page.url = '/environments/abc/requests?period=7D&page=2&open=a1';
    await click(line('/a'));
    expect(openRows()).toEqual([]);
    expect(visits()[1]).toEqual(['/environments/abc/requests?period=7D&page=2', ['opened', 'query']]);

    await answer({ query: { open: null } });
    expect(openRows()).toEqual([]);
    expect(mounted.text()).not.toContain('could not').not.toContain('failed');
});

it('toggles once with a click on the chevron', async () => {
    await open();
    await click(chevron('/b'));

    expect(openRows()).toEqual(['/b']);
    expect(visits()).toHaveLength(1);
});

it('shows only what belongs to the open row, one at a time', async () => {
    await open({ open: 'a1' }, { opened: openedOf('a1', 1) });
    expect(openRows()).toEqual(['/a']);

    await click(line('/b'));
    expect(openRows()).toEqual(['/b']);
    expect(mounted.text()).toContain('Loading').not.toContain('over the last');
});

it('says that the events could not be loaded, and tries again', async () => {
    await open();
    await click(line('/a'));
    await finish();
    expect(openRows()).toEqual(['/a']);
    expect(mounted.text()).toContain('The request for these events failed.');

    await tryAgain();
    expect(visits()[1]).toEqual(visits()[0]);
    expect(openRows()).toEqual(['/a']);
    expect(mounted.text()).toContain('Loading');

    // ClickHouse is unavailable.
    await answer({ query: { open: 'a1' }, opened: null });
    expect(mounted.text()).toContain('cannot reach its event storage');

    // Which says nothing about another row.
    await click(line('/b'));
    expect(mounted.text()).toContain('Loading').not.toContain('cannot reach');
});

it('shows the result of trying again, although the address stays the same', async () => {
    // A shared link, opened while ClickHouse was unavailable.
    await open({ open: 'a1' }, { opened: null });
    const { query } = props;
    expect(mounted.text()).toContain('cannot reach its event storage');

    // It still is.
    await tryAgain();
    expect(mounted.text()).toContain('Loading').not.toContain('cannot reach');
    await answer({ opened: null });
    expect(mounted.text()).toContain('cannot reach its event storage').not.toContain('Loading');

    // The request itself fails, which the earlier answer must not hide.
    await tryAgain();
    await finish();
    expect(mounted.text()).toContain('The request for these events failed.').not.toContain('Loading');

    await tryAgain();
    await answer({ opened: openedOf('a1', 3) });
    expect(mounted.text()).toContain('GET /a over the last 7 days').not.toContain('Loading');
    expect(props.query).toBe(query);
});

it('shows a row that was left and clicked again before any answer', async () => {
    await open({ open: 'a1' }, { opened: openedOf('a1', 1) });
    await click(line('/b'));
    await click(line('/a'));
    await answer({ opened: openedOf('a1', 2) });

    expect(openRows()).toEqual(['/a']);
    expect(mounted.text()).toContain('GET /a over the last 7 days').not.toContain('Loading');
});

it.each([
    ['a1', ['opened']],
    [null, []],
])('asks for the open row too when the whole page tries again, with %s open', async (id, more) => {
    await open({ open: id }, { summary: null, chart: null, table: null, opened: null });
    await tryAgain();

    expect(router.visit.mock.calls[0][1].only).toEqual(['period', 'summary', 'chart', 'table', 'query', ...more]);
});

it('opens nothing for a hash that matches no row', async () => {
    await open({ open: 'c3' }, { opened: openedOf('c3', 0) });

    expect(openRows()).toEqual([]);
    expect(mounted.text()).not.toContain('over the last').not.toContain('Loading');
});
