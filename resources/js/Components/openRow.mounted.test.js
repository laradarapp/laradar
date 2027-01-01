// @vitest-environment mounted
import { nextTick, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '../testing/mount.js';
import Cache from '../Pages/Events/Cache.vue';
import Commands from '../Pages/Events/Commands.vue';
import Execution from '../Pages/Events/Execution.vue';
import Exceptions from '../Pages/Events/Exceptions.vue';
import Group from '../Pages/Events/Group.vue';
import Jobs from '../Pages/Events/Jobs.vue';
import Mail from '../Pages/Events/Mail.vue';
import Notifications from '../Pages/Events/Notifications.vue';
import OutgoingRequests from '../Pages/Events/OutgoingRequests.vue';
import Queries from '../Pages/Events/Queries.vue';
import Requests from '../Pages/Events/Requests.vue';
import ScheduledTasks from '../Pages/Events/ScheduledTasks.vue';
import Users from '../Pages/Events/Users.vue';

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

async function open(query = {}, rest = {}, component = Requests) {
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
    mounted = mount(component, props);
    await nextTick();
}

/** Clicks as a browser does: on the element, and then on each that holds it. */
async function click(element) {
    for (let each = element; each; each = each.parent) {
        each.props.onClick?.({ target: element });
    }
    await nextTick();
}

const chevron = (route) => mounted.all('button').find((button) => button.props['aria-label']?.endsWith(route));
const line = (route) => chevron(route).parent.parent;
const expandedButton = () => mounted.all('button').find((button) => button.props['aria-expanded'] === true);
const openRows = () => ['/a', '/b'].filter((route) => chevron(route).props['aria-expanded'] === true);
/** Whether the shape of what comes is drawn. */
const isLoading = () => mounted.all('div').some((element) => element.props.role === 'status');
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
    vi.stubGlobal('document', Object.assign(new EventTarget(), { body: {}, querySelector: () => expandedButton() }));
    router.get.mockClear();
    router.visit.mockClear();
});

it('opens a row at once, with one visit, and closes it with a second click', async () => {
    await open();
    expect(openRows()).toEqual([]);

    await click(line('/a').children[1]);
    expect(openRows()).toEqual(['/a']);
    expect(isLoading()).toBe(true);
    expect(visits()).toEqual([['/environments/abc/requests?period=7D&page=2&open=a1', ['opened', 'query']]]);

    await answer({ query: { open: 'a1' }, opened: openedOf('a1', 40_110) });
    expect(mounted.text()).toContain('GET /a over the last 7 days');
    expect(isLoading()).toBe(false);

    page.url = '/environments/abc/requests?period=7D&page=2&open=a1';
    await click(line('/a'));
    expect(openRows()).toEqual([]);
    expect(visits()[1]).toEqual(['/environments/abc/requests?period=7D&page=2', ['opened', 'query']]);

    await answer({ query: { open: null } });
    expect(openRows()).toEqual([]);
    expect(mounted.text()).not.toContain('could not').not.toContain('failed');
});

it('closes the open row with Escape, unless the key is for something else', async () => {
    await open({ open: 'a1' }, { opened: openedOf('a1', 1) });
    const press = async (key, target) => {
        document.dispatchEvent(Object.defineProperty(Object.assign(new Event('keydown'), { key }), 'target', { value: target }));
        await nextTick();
    };
    await press('Escape', { closest: () => null });
    await press('Enter', document.body);
    expect(openRows()).toEqual(['/a']);

    await press('Escape', { closest: (selector) => selector === 'table' });
    expect(openRows()).toEqual([]);
    // What had the focus may have been in what has closed.
    expect(chevron('/a').isFocused).toBe(true);
    expect(visits()).toHaveLength(1);

    // Nothing is open.
    await press('Escape', document.body);
    expect(visits()).toHaveLength(1);
    mounted.unmount();
});

it('leaves the row as it is after a click on a link in it', async () => {
    await open();
    const cell = line('/a').children[1];
    cell.closest = (selector) => selector === 'a' && cell;
    await click(cell);

    expect(openRows()).toEqual([]);
    expect(visits()).toEqual([]);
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
    expect(isLoading()).toBe(true);
    expect(mounted.text()).not.toContain('over the last');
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
    expect(isLoading()).toBe(true);

    // ClickHouse is unavailable.
    await answer({ query: { open: 'a1' }, opened: null });
    expect(mounted.text()).toContain('cannot reach its event storage');

    // Which says nothing about another row.
    await click(line('/b'));
    expect(isLoading()).toBe(true);
    expect(mounted.text()).not.toContain('cannot reach');
});

it('shows the result of trying again, although the address stays the same', async () => {
    // A shared link, opened while ClickHouse was unavailable.
    await open({ open: 'a1' }, { opened: null });
    const { query } = props;
    expect(mounted.text()).toContain('cannot reach its event storage');

    // It still is.
    await tryAgain();
    expect(isLoading()).toBe(true);
    expect(mounted.text()).not.toContain('cannot reach');
    await answer({ opened: null });
    expect(mounted.text()).toContain('cannot reach its event storage');
    expect(isLoading()).toBe(false);

    // The request itself fails, which the earlier answer must not hide.
    await tryAgain();
    await finish();
    expect(mounted.text()).toContain('The request for these events failed.');
    expect(isLoading()).toBe(false);

    await tryAgain();
    await answer({ opened: openedOf('a1', 3) });
    expect(mounted.text()).toContain('GET /a over the last 7 days');
    expect(isLoading()).toBe(false);
    expect(props.query).toBe(query);
});

it('shows a row that was left and clicked again before any answer', async () => {
    await open({ open: 'a1' }, { opened: openedOf('a1', 1) });
    await click(line('/b'));
    await click(line('/a'));
    await answer({ opened: openedOf('a1', 2) });

    expect(openRows()).toEqual(['/a']);
    expect(mounted.text()).toContain('GET /a over the last 7 days');
    expect(isLoading()).toBe(false);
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
    expect(mounted.text()).not.toContain('over the last');
    expect(isLoading()).toBe(false);
});

const lastSeen = '2026-12-29T14:02:11.482000Z';

it.each([
    ['Queries', Queries, { query: '/a', connection: 'pgsql', total_time: 1 }],
    ['Outgoing requests', OutgoingRequests, { host: '/a' }],
    ['Jobs', Jobs, { job: '/a', queue: 'default', queued: 1, processed: 1, released: 0, failed: 0 }],
    ['Exceptions', Exceptions, { exception: '/a', message: 'm', location: 'a.php:1', is_unhandled: true, users: 1, last_seen: lastSeen }],
    ['Commands', Commands, { command: '/a', successful: 1, failed: 0 }],
    ['Scheduled tasks', ScheduledTasks, { task: '/a', schedule: '* * * * *', processed: 1, skipped: 0, failed: 0, last_run: lastSeen }],
    ['Mail', Mail, { mailable: '/a', sent: 1, last_sent: lastSeen }],
    ['Notifications', Notifications, { notification: '/a', channel: 'mail', sent: 1, last_sent: lastSeen }],
    ['Cache', Cache, { key: '/a', hits: 1, misses: 0, hit_rate: 1, writes: 0, deletes: 0, failures: 0 }],
    // Its rows are known by the hash of the user's id, which is a column.
    ['Users', Users, { id: '1207', group: 'a1', name: '/a', username: '', exceptions: 0, last_seen: lastSeen }, { users: 1, requests: 1, all_requests: 2 }],
])('opens a row on the page %s too, and asks for it again with the whole page', async (_, component, names, summary) => {
    const table = { rows: [{ ...rowOf('a1', '/a'), ...names }], total: 1, page: 1, per_page: 25 };
    await open({}, { table, ...(summary && { summary }) }, component);
    await click(line('/a').children[1]);

    expect(chevron('/a').props['aria-expanded']).toBe(true);
    expect(visits()).toEqual([['/environments/abc/requests?period=7D&page=2&open=a1', ['opened', 'query']]]);

    await answer({ query: { open: 'a1' }, opened: openedOf('a1', 7) });
    expect(mounted.text()).toContain('/a over the last 7 days');
    expect(isLoading()).toBe(false);

    await open({ open: 'a1' }, { summary: null, chart: null, table: null, opened: null }, component);
    await tryAgain();
    expect(router.visit.mock.calls[0][1].only).toContain('opened');
});

const frames = [{ file: 'app/Cart.php', line: 88, class: 'App\\Cart', function: 'total' }];
const chevrons = () => mounted.all('button').filter((button) => button.props['aria-label']?.startsWith('Stack trace of'));

it('opens the stack trace of an exception of a group, and nothing for one that has no id', async () => {
    const row = { time: lastSeen, message: 'm', handled: 0, user: null, execution: null, open: null };
    const table = { rows: [row, { ...row, open: 'e1.5' }], total: 2, page: 2, per_page: 1, last_page: 2 };
    await open({}, { type: 'exceptions', group: { exception: 'LogicException', location: 'a.php:1' }, table }, Group);

    expect(chevrons()).toHaveLength(1);
    const [closed, opening] = mounted.all('tr').filter(({ props: { class: classes } }) => /border-t/.test(JSON.stringify(classes))).slice(-2);
    await click(closed.children[1]);
    expect(visits()).toEqual([]);

    await click(opening.children[1]);
    expect(visits()).toEqual([['/environments/abc/requests?period=7D&page=2&open=e1.5', ['opened', 'query']]]);
    await finish();
    expect(mounted.text()).toContain('The request for this stack trace failed.');

    await tryAgain();
    await answer({ query: { open: 'e1.5' }, opened: { id: 'e1.5', frames } });
    expect(mounted.text()).toContain('Cart->total').toContain('app/Cart.php:88');
});

it('opens one log line or exception of a timeline at a time', async () => {
    const line = { offset: 1, kind: 'log', label: 'Same', detail: 'error', duration: null, group: null, attempts: null, open: 'log.5.0' };
    const rows = [line, { ...line, open: 'log.5.1' }, { ...line, kind: 'exception', label: 'LogicException', group: 'g1', open: 'g1.5' }];
    await open({}, { period: '7D', execution: { id: 'e1', type: null }, timeline: { rows, total: 3 } }, Execution);
    const buttons = () => mounted.all('button').filter((button) => button.props['aria-label']);
    const expanded = () => buttons().map(({ props }) => props['aria-expanded']);
    expect(buttons().map(({ props }) => props['aria-label'])).toEqual(['Log line Same', 'Log line Same', 'Stack trace of LogicException']);

    await click(buttons()[1]);
    expect(expanded()).toEqual([false, true, false]);
    expect(visits()).toEqual([['/environments/abc/requests?period=7D&page=2&open=log.5.1', ['opened', 'query']]]);
    await finish();
    expect(mounted.text()).toContain('The request for this log line failed.');

    await tryAgain();
    const stored = { time: lastSeen, level: 'error', message: 'Same, and the rest of it', context: [] };
    await answer({ query: { open: 'log.5.1' }, opened: { id: 'log.5.1', line: stored } });
    expect(mounted.text()).toContain('Same, and the rest of it').toContain('This line has no context.');

    await click(buttons()[2]);
    expect(expanded()).toEqual([false, false, true]);
    expect(mounted.text()).not.toContain('the rest of it');
    await answer({ query: { open: 'g1.5' }, opened: { id: 'g1.5', message: 'No total for this cart', frames } });
    expect(mounted.text()).toContain('No total for this cart').toContain('Cart->total');
});

it('opens the stack trace of an exception in a timeline, and no other line', async () => {
    const line = { offset: 1, kind: 'query', label: 'select 1', detail: 'pgsql', duration: 1, group: 'q1', attempts: null, open: null };
    const execution = { id: 'e1', type: null };
    const timeline = { rows: [line, { ...line, kind: 'exception', label: 'LogicException', duration: null, open: 'g1.5' }], total: 2 };
    await open({ open: 'g1.5' }, { period: '7D', execution, timeline, opened: { id: 'g1.5', frames: [] } }, Execution);

    expect(chevrons().map(({ props }) => [props['aria-label'], props['aria-expanded']])).toEqual([['Stack trace of LogicException', true]]);
    expect(mounted.text()).toContain('No stack trace was recorded.');

    await open({}, { period: '7D', execution, timeline: { rows: [line], total: 1 } }, Execution);
    expect(chevrons()).toEqual([]);
    expect(mounted.text()).not.toContain('Details');
});

it('opens a query of a timeline with a click, tries again after a failure, and closes it with Escape', async () => {
    const line = { offset: 1, kind: 'query', label: 'select 1', detail: 'pgsql', duration: 1, group: 'q1', attempts: null, open: 'query.5.0' };
    const rows = [line, { ...line, kind: 'outgoing_request', label: 'api.test', detail: '200', open: 'outgoing.5.0' }];
    await open({}, { period: '7D', execution: { id: 'e1', type: null }, timeline: { rows, total: 2 } }, Execution);
    const buttons = () => mounted.all('button').filter((button) => button.props['aria-label']);
    const expanded = () => buttons().map(({ props }) => props['aria-expanded']);
    expect(buttons().map(({ props }) => props['aria-label'])).toEqual(['Query select 1', 'Outgoing request to api.test']);

    await click(buttons()[0].parent.parent.children[1]);
    expect(expanded()).toEqual([true, false]);
    expect(isLoading()).toBe(true);
    expect(visits()).toEqual([['/environments/abc/requests?period=7D&page=2&open=query.5.0', ['opened', 'query']]]);
    await finish();
    expect(mounted.text()).toContain('The request for this query failed.');

    await tryAgain();
    const event = { sql: 'select 1 -- and the rest of it', connection: 'pgsql', duration: 1, execution_type: null, execution_name: '' };
    await answer({ query: { open: 'query.5.0' }, opened: { id: 'query.5.0', event, summary: null } });
    expect(mounted.text()).toContain('and the rest of it').toContain('This query over the last 7 days');

    // Only the figures are missing.
    await tryAgain();
    expect(visits()).toHaveLength(3);
    expect(visits()[2]).toEqual(visits()[0]);
    expect(isLoading()).toBe(true);
    await answer({ opened: { id: 'query.5.0', event, summary: null } });
    expect(mounted.text()).toContain('and the rest of it').toContain('These figures are unavailable');

    document.dispatchEvent(Object.defineProperty(Object.assign(new Event('keydown'), { key: 'Escape' }), 'target', { value: document.body }));
    await nextTick();
    expect(expanded()).toEqual([false, false]);
    expect(mounted.text()).not.toContain('the rest of it');
    mounted.unmount();
});
