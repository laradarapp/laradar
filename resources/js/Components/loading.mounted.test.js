// @vitest-environment mounted
import { h, nextTick, reactive, shallowReactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import Index from '../Pages/Environments/Index.vue';
import Execution from '../Pages/Events/Execution.vue';
import Group from '../Pages/Events/Group.vue';
import Logs from '../Pages/Events/Logs.vue';
import Overview from '../Pages/Events/Overview.vue';
import Queries from '../Pages/Events/Queries.vue';
import Requests from '../Pages/Events/Requests.vue';
import User from '../Pages/Events/User.vue';
import { mount } from '../testing/mount.js';

const listeners = vi.hoisted(() => ({ start: new Set(), finish: new Set() }));
const page = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default?.()),
    router: {
        on(name, listener) {
            listeners[name].add(listener);

            return () => listeners[name].delete(listener);
        },
        get: vi.fn(),
        visit: vi.fn(),
    },
    usePage: () => reactive(page),
}));
// These need a browser.
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));
vi.mock('@/Components/AppSparkline.vue', () => ({ default: { render: () => null } }));
vi.mock('@/Components/Form/AppSelect.vue', () => ({ default: { render: () => null } }));
vi.mock('@/Components/AppEmptyPeriod.vue', () => ({ default: { props: ['current'], render: ({ current }) => h('p', `Nothing in ${current}`) } }));

const periods = { '24H': { value: '24H', width: 3_600, now: 1_798_600_000 }, '7D': { value: '7D', width: 21_600, now: 1_798_600_000 } };
const frame = { periods: ['24H', '7D'], levels: ['error'], query: { search: '', sort: 'total', descending: true, open: null, list: 'requests' } };
const responses = { events: 2, previous: 0, success: 1, client_errors: 0, server_errors: 0, average: 1, slowest: 1, p95: 1, p99: 1 };
const chart = { starts: [], series: {} };
const routeOf = (route) => ({ id: 'a1', method: 'GET', route, success: 1, client_errors: 0, server_errors: 0, total: 1, average: 1, p95: 1 });
const tableOf = (...rows) => ({ rows, total: 60, page: 1, per_page: 25, last_page: 3 });
const figuresOf = (route) => ({ summary: responses, chart, table: tableOf(routeOf(route)) });
const shop = '/environments/abc/requests';

let current, mounted;

const goTo = (url) => Object.assign(reactive(page), { url, props: { environment: { uuid: 'abc' }, switcher: { teams: [{ id: 1 }] } } });

/** What Inertia does for a visit: the address and the props change, and a new component takes the place of the last one. */
async function visit(component, url, props) {
    goTo(url);
    current.visit = { component, key: current.visit.key + 1, props: reactive({ ...frame, ...props }) };
    await nextTick();
}

/**
 * What it does for an entry of the history that it cannot use, such as one of an older version: the same component gets the
 * props of the other address.
 */
async function goBackTo(url, props) {
    goTo(url);
    const { props: last } = current.visit;
    Object.keys(last).forEach((name) => !(name in props) && !(name in frame) && delete last[name]);
    Object.assign(last, { ...frame, ...props });
    await nextTick();
}

async function arrive(props) {
    Object.assign(current.visit.props, props);
    await nextTick();
}

/** Of the request that Inertia makes for the props that come after the page. */
async function send(name, visit) {
    for (const listener of [...listeners[name]]) {
        await listener({ detail: { visit } });
    }
    await nextTick();
}
const figures = { id: 7, only: ['summary', 'chart', 'table'] };

async function wait(time) {
    vi.advanceTimersByTime(time);
    await nextTick();
}

const classesOf = ({ props }) => JSON.stringify(props.class ?? '');
const everything = () => ['div', 'tr', 'dl'].flatMap((type) => mounted.all(type));
const isDimmed = () => everything().some((element) => classesOf(element).includes('is-old'));
const isInert = () => ['div', 'tbody'].flatMap((type) => mounted.all(type)).some(({ props }) => props.inert === true);
const spinners = () => mounted.all('svg').filter((element) => classesOf(element).includes('animate-spin')).length;
const hasPlace = () => mounted.all('div').some(({ props }) => props.role === 'status');

beforeEach(() => {
    vi.useFakeTimers({ now: new Date('2026-12-30T12:00:00Z') });
    current = shallowReactive({ visit: { component: { render: () => null }, key: 0, props: {} } });
    vi.stubGlobal('document', Object.assign(new EventTarget(), { activeElement: null }));
    mounted = mount({ render: () => h(current.visit.component, { key: current.visit.key, ...current.visit.props }) });
});

afterEach(() => {
    mounted.unmount();
    vi.unstubAllGlobals();
    vi.useRealTimers();
});

it('draws no spinner for figures that arrive within 150 ms, and one after', async () => {
    await visit(Requests, shop, { period: periods['24H'] });
    expect(mounted.text()).toContain('Requests').toContain('7D').not.toContain('Loading');
    expect(hasPlace()).toBe(true);

    await wait(149);
    expect(spinners()).toBe(0);
    await wait(1);
    expect(spinners()).toBe(1);
    expect(mounted.text()).toContain('Loading');

    await arrive(figuresOf('/new'));
    expect(mounted.text()).toContain('/new').not.toContain('Loading');
    expect([spinners(), hasPlace(), isDimmed(), isInert()]).toEqual([0, false, false, false]);
});

it('keeps the figures while the same page loads those of another period, and dims them after a moment', async () => {
    await visit(Requests, shop, { period: periods['24H'] });
    await arrive(figuresOf('/old'));
    await visit(Requests, `${shop}?period=7D`, { period: periods['7D'] });

    // With the words of the period that they belong to.
    expect(mounted.text()).toContain('/old').toContain('Last 7 days').toContain('per hour');
    expect([isInert(), isDimmed(), hasPlace()]).toEqual([true, false, false]);
    expect(mounted.text()).not.toContain('Loading');
    await wait(150);
    expect([isInert(), isDimmed(), spinners()]).toEqual([true, true, 0]);
    // For a screen reader, which the rest is hidden from now.
    expect(mounted.text()).toContain('Loading the new figures');

    await arrive(figuresOf('/new'));
    expect(mounted.text()).toContain('/new').not.toContain('/old').not.toContain('per hour').not.toContain('Loading');
    expect([isInert(), isDimmed()]).toEqual([false, false]);
});

it('keeps them through several changes of the period before any answer', async () => {
    await visit(Requests, shop, { period: periods['24H'] });
    await arrive(figuresOf('/old'));
    await visit(Requests, `${shop}?period=7D`, { period: periods['7D'] });
    await visit(Requests, `${shop}?period=24H`, { period: periods['24H'] });

    expect(mounted.text()).toContain('/old');
});

it.each([
    ['another page', Queries, '/environments/abc/queries'],
    ['another environment', Requests, '/environments/def/requests'],
    ['a group', Group, `${shop}/a1`],
])('shows nothing of it on %s, nor on the way back', async (_, component, url) => {
    await visit(Requests, shop, { period: periods['24H'] });
    await arrive(figuresOf('/old'));
    await visit(component, url, { period: periods['24H'], type: 'requests' });
    expect(mounted.text()).not.toContain('/old');
    expect(hasPlace()).toBe(true);

    await visit(Requests, shop, { period: periods['24H'] });
    expect(mounted.text()).not.toContain('/old');
    expect(hasPlace()).toBe(true);
});

it('shows nothing of it when the same component goes on with another address', async () => {
    const other = '/environments/def/requests';
    await visit(Requests, shop, { period: periods['24H'] });
    await arrive(figuresOf('/old'));
    await visit(Requests, `${shop}?period=7D`, { period: periods['7D'] });
    await arrive(figuresOf('/newer'));
    await goBackTo(other, { period: periods['24H'] });
    expect(mounted.text()).not.toContain('/old').not.toContain('/newer');
    expect(hasPlace()).toBe(true);

    // What it shows there now belongs to neither address for the next page.
    await arrive(figuresOf('/other'));
    await visit(Requests, shop, { period: periods['24H'] });
    expect(mounted.text()).not.toContain('/old').not.toContain('/other');
});

it('forgets them when a page without figures was shown in between', async () => {
    await visit(Requests, shop, { period: periods['24H'] });
    await arrive(figuresOf('/old'));
    await visit({ render: () => null }, '/environments/abc/settings', {});
    await visit(Requests, shop, { period: periods['24H'] });

    expect(mounted.text()).not.toContain('/old');
});

it('shows the failed state, and never the old figures again, when the request for the new ones fails', async () => {
    await visit(Requests, shop, { period: periods['24H'] });
    await arrive(figuresOf('/old'));
    await visit(Requests, `${shop}?period=7D`, { period: periods['7D'] });
    await send('finish', figures);
    expect(mounted.text()).toContain('Request data could not be loaded').toContain('Try again').not.toContain('/old');

    await visit(Requests, shop, { period: periods['24H'] });
    expect(mounted.text()).not.toContain('/old');
    expect(hasPlace()).toBe(true);
});

it('says that the figures are unavailable instead of keeping the old ones', async () => {
    await visit(Requests, shop, { period: periods['24H'] });
    await arrive(figuresOf('/old'));
    await visit(Requests, `${shop}?period=7D`, { period: periods['7D'] });
    await arrive({ summary: null, chart: null, table: null });
    expect(mounted.text()).toContain('Request data is unavailable').not.toContain('/old');

    await visit(Requests, shop, { period: periods['24H'] });
    expect(mounted.text()).not.toContain('/old');
});

it('keeps an empty period with its own name', async () => {
    await visit(Requests, shop, { period: periods['24H'] });
    await arrive({ ...figuresOf('/old'), summary: { ...responses, events: 0 } });
    await visit(Requests, `${shop}?period=7D`, { period: periods['7D'] });

    expect(mounted.text()).toContain('Nothing in 24H');
});

it('dims only the rows while the table is asked for again', async () => {
    await visit(Requests, shop, { period: periods['24H'] });
    await arrive(figuresOf('/old'));
    const sorting = { id: 1, only: ['table', 'query'] };
    await send('start', sorting);
    expect([isInert(), isDimmed()]).toEqual([true, false]);
    expect(mounted.all('tbody')[0].props.inert).toBe(true);

    await wait(150);
    expect(everything().filter((element) => classesOf(element).includes('is-old')).map(({ type }) => type)).toEqual(['tr']);

    // Another order, which takes its place: the first one ends after it has begun.
    await send('start', { ...sorting, id: 2 });
    await send('finish', { ...sorting, interrupted: true });
    expect(isInert()).toBe(true);
    await send('finish', { ...sorting, id: 2 });
    expect([isInert(), isDimmed()]).toEqual([false, false]);
    expect(mounted.text()).toContain('/old');
});

it('leaves the focus in the rows while the table is asked for again', async () => {
    await visit(Requests, shop, { period: periods['24H'] });
    await arrive(figuresOf('/old'));
    const [body] = mounted.all('tbody');
    [document.activeElement] = body.children.filter(({ type }) => type === 'tr');
    await send('start', { id: 1, only: ['table', 'query'] });
    expect(body.props.inert).toBe(false);
    expect(classesOf(body)).toContain('pointer-events-none');

    await send('finish', { id: 1, only: ['table', 'query'] });
    expect(classesOf(body)).not.toContain('"pointer-events-none":true');
});

it('leaves the rows alone while only one of them opens', async () => {
    await visit(Requests, shop, { period: periods['24H'] });
    await arrive(figuresOf('/old'));
    await send('start', { id: 1, only: ['opened', 'query'] });
    await wait(150);

    expect([isInert(), isDimmed()]).toEqual([false, false]);
});

const openedOf = (id, total) => ({ id, chart, rows: [], total });
const open = { ...frame.query, open: 'a1' };

const shapes = () => everything().filter((element) => classesOf(element).includes('animate-pulse')).length;

it('draws the shape of an open row at once, and no spinner', async () => {
    await visit(Requests, `${shop}?open=a1`, { period: periods['24H'], query: open });
    await arrive(figuresOf('/a'));
    const area = () => everything().filter((element) => classesOf(element).includes('h-[266px]')).length;
    const chartPlaces = () => everything().concat(mounted.all('section')).filter((element) => classesOf(element).includes('w-[36%]')).length;
    // The chart already has its width.
    expect([shapes(), area(), chartPlaces()]).toEqual([1, 1, 1]);
    expect(mounted.text()).toContain('Loading');
    await wait(150);
    expect([shapes(), spinners()]).toEqual([1, 0]);

    await arrive({ opened: openedOf('a1', 40) });
    expect([shapes(), area(), chartPlaces(), hasPlace()]).toEqual([0, 1, 1, false]);
    expect(mounted.text()).toContain('All 40').not.toContain('Loading');

    // The same row over another period.
    await visit(Requests, `${shop}?open=a1&period=7D`, { period: periods['7D'], query: open });
    await arrive(figuresOf('/a'));
    await wait(150);
    expect([shapes(), isDimmed()]).toEqual([0, true]);
});

it.each([
    ['a stack trace', 'exception', 'g1.5', { message: 'No total', frames: [] }],
    ['a log line', 'log', 'log.5.0', { line: { time: '2026-12-29T14:02:11.482000Z', level: 'error', message: 'No total', context: [] } }],
    ['a query', 'query', 'query.5.0', { event: { sql: 'select "No total"', connection: 'pgsql', duration: 1, execution_type: null, execution_name: '' }, summary: null }],
    ['an outgoing request', 'outgoing_request', 'outgoing.5.0', { event: { host: 'No total', status: 200, duration: 1, execution_type: null, execution_name: '' }, summary: null }],
])('draws the shape of %s at once, and no spinner', async (_, kind, id, opened) => {
    const line = { offset: 1, kind, label: 'Same', detail: '', duration: null, group: null, attempts: null, open: id };
    await visit(Execution, `/environments/abc/executions/e1?open=${id}`, { period: '24H', query: { open: id } });
    expect(shapes()).toBe(0);
    await arrive({ execution: { id: 'e1', type: null, name: null, duration: null }, timeline: { rows: [line], total: 1 } });
    expect(shapes()).toBe(1);
    await wait(150);
    expect([shapes(), spinners()]).toEqual([1, 0]);

    await arrive({ opened: { id, ...opened } });
    expect([shapes(), hasPlace()]).toEqual([0, false]);
    expect(mounted.text()).toContain('No total');
});

it('keeps what an open row shows, with its period, until the new events are there', async () => {
    await visit(Requests, `${shop}?open=a1`, { period: periods['24H'], query: open });
    await arrive({ ...figuresOf('/a'), opened: openedOf('a1', 40) });
    await visit(Requests, `${shop}?open=a1&period=7D`, { period: periods['7D'], query: open });
    await arrive(figuresOf('/a'));
    expect(mounted.text()).toContain('GET /a over the last 24 hours').toContain('All 40');
    expect([isInert(), isDimmed()]).toEqual([true, false]);
    await wait(150);
    expect(isDimmed()).toBe(true);

    await arrive({ opened: openedOf('a1', 70) });
    expect(mounted.text()).toContain('GET /a over the last 7 days').toContain('All 70');
    expect([isInert(), isDimmed()]).toEqual([false, false]);
});

it('shows nothing of an open row when the same component goes on with another address', async () => {
    await visit(Requests, `${shop}?open=a1`, { period: periods['24H'], query: open });
    await arrive({ ...figuresOf('/a'), opened: openedOf('a1', 40) });
    await visit(Requests, `${shop}?open=a1&period=7D`, { period: periods['7D'], query: open });
    await goBackTo('/environments/def/requests?open=a1', { period: periods['24H'], query: open, ...figuresOf('/a') });

    expect(mounted.text()).toContain('/a').not.toContain('All 40');
    expect(hasPlace()).toBe(true);
});

it('does not keep it when the request for the new events fails, nor for another row', async () => {
    await visit(Requests, `${shop}?open=a1`, { period: periods['24H'], query: open });
    await arrive({ ...figuresOf('/a'), opened: openedOf('a1', 40) });
    await visit(Requests, `${shop}?open=a1&period=7D`, { period: periods['7D'], query: open });
    await arrive(figuresOf('/a'));
    await send('finish', { only: ['opened'] });
    expect(mounted.text()).toContain('The request for these events failed.').not.toContain('All 40');

    mounted.all('button').find(({ children }) => children.some(({ text }) => text.includes('Try again'))).props.onClick();
    await nextTick();
    expect(router.get).toHaveBeenCalled();
    expect(mounted.text()).not.toContain('All 40');
    expect(hasPlace()).toBe(true);
    await send('start', { only: [], async: false });
    await send('finish', { only: [], async: false });

    await arrive({ opened: openedOf('a1', 40) });
    await visit(Requests, `${shop}?open=b2`, { period: periods['24H'], query: { ...open, open: 'b2' } });
    await arrive({ ...figuresOf('/b'), table: tableOf({ ...routeOf('/b'), id: 'b2' }) });
    expect(mounted.text()).not.toContain('All 40');
    expect(hasPlace()).toBe(true);
});

const event = { time: '2026-12-29T14:02:11.482000Z', message: 'm', level: 'error', label: '/old', duration: 1, execution: null, user: null, context: [] };
const run = { execution_type: 'request', execution_name: 'GET /old' };
const workOf = (name) => ({ rows: [{ type: 'command', name, total: 1, total_time: 1, average: 1, execution: null, id: name }], total: 1 });
const overviewOf = (job) => ({
    summary: { requests: responses, exceptions: { events: 0, groups: 0, unhandled: 0, unhandled_groups: 0, users: 0 }, jobs: { attempts: 1, processed: 1, released: 0, failed: 0 } },
    chart: { requests: chart, jobs: chart, exceptions: { starts: [], series: { handled: [], unhandled: [] } } },
    table: { exceptions: [], jobs: [{ id: 'j', job, queue: 'q', total: 1, processed: 1, released: 0, failed: 0, average: 1 }] },
});
const home = { team: { id: 1, name: 'Acme' }, environments: [{ uuid: 'abc', name: 'Shop', classification: 'Testing' }], retention_days: 30 };
const monthOf = (events) => ({ figures: { abc: { this_month: events, last_month: 0, last_month_so_far: 0, last_event_at: null, days: [1] } } });
const execution = { id: 'e1', type: null, name: null, duration: null };
const lineOf = (label) => ({ offset: 1, kind: 'query', label, detail: '', duration: 1, group: null, attempts: null, open: null });

it.each([
    ['Logs', Logs, { summary: { events: 1 }, chart, table: tableOf({ ...event, ...run, message: '/old' }) }],
    ['Overview', Overview, overviewOf('/old'), { environment: { uuid: 'abc' } }],
    ['a user', User, { person: { id: '7', name: '/old', username: '' }, summary: { events: 1, requests: 1, exceptions: 0 }, chart, table: tableOf({ ...event, outcome: 200 }) }],
    ['a group', Group, { group: { mailable: '/old' }, summary: responses, chart, table: tableOf(event), callers: workOf('a') }, { type: 'mail' }],
    ['an execution', Execution, { execution, timeline: { rows: [lineOf('/old')], total: 1 } }, { period: '24H' }],
    ['Home', Index, monthOf(4_321), home, '4,321'],
])('keeps what %s shows too, and waits before it says that anything loads', async (_, component, answer, rest = {}, shown = '/old') => {
    await visit(component, '/somewhere', { period: periods['24H'], ...rest });
    await wait(149);
    expect(spinners()).toBe(0);
    await wait(1);
    expect(spinners()).toBeGreaterThan(0);

    await arrive(answer);
    expect(mounted.text()).toContain(shown);
    expect([spinners(), isDimmed()]).toEqual([0, false]);

    await visit(component, '/somewhere?period=7D', { period: periods['7D'], ...rest });
    await wait(150);
    expect(mounted.text()).toContain(shown);
    expect([spinners(), isDimmed()]).toEqual([0, true]);

    await visit(component, '/elsewhere', { period: periods['7D'], ...rest });
    expect(mounted.text()).not.toContain(shown);
});

it('keeps each table of work until its own request is answered, and not once that failed', async () => {
    const answer = { group: { query: 'select 1', connection: 'pgsql' }, summary: { ...responses, total_time: 1 }, chart, table: tableOf(event) };
    const url = '/environments/abc/queries/g1';
    await visit(Group, url, { period: periods['24H'], type: 'queries' });
    await arrive(answer);
    expect(hasPlace()).toBe(true);
    await wait(150);
    expect(mounted.text()).toContain('Ran by: loading');
    await arrive({ callers: workOf('orders:old') });
    expect(mounted.text()).toContain('orders:old').not.toContain('loading');

    await visit(Group, `${url}?period=7D`, { period: periods['7D'], type: 'queries' });
    await arrive(answer);
    await wait(150);
    expect(mounted.text()).toContain('orders:old');
    expect([isInert(), isDimmed(), spinners()]).toEqual([true, true, 0]);

    await send('finish', { only: ['callers'] });
    expect(mounted.text()).toContain('Ran by: not loaded').not.toContain('orders:old');
});
