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

/** What Inertia does when the answer arrives. */
async function answer(changes) {
    Object.assign(props, { ...changes, query: { ...props.query, ...changes.query } });
    await finish();
}

async function finish() {
    for (const listener of listeners.finish) {
        await listener({ detail: { visit: { only: ['opened', 'query'] } } });
    }
    await nextTick();
}

beforeEach(() => router.get.mockClear());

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

    const retry = mounted.all('button').find(({ children }) => children.some(({ text }) => text.includes('Try again')));
    await click(retry);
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

it('opens nothing for a hash that matches no row', async () => {
    await open({ open: 'c3' }, { opened: openedOf('c3', 0) });

    expect(openRows()).toEqual([]);
    expect(mounted.text()).not.toContain('over the last').not.toContain('Loading');
});
