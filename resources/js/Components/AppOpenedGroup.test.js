import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import AppOpenedGroup from './AppOpenedGroup.vue';

const drawn = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Link: (props, { slots }) => h('a', props, slots.default()),
    usePage: () => ({ url: '/environments/abc/requests?period=7D&search=x&open=a1', props: { environment: { uuid: 'abc' } } }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({
    default: (_, { attrs }) => {
        Object.assign(drawn, attrs);

        return null;
    },
}));

const row = { id: 'a1', method: 'POST', route: '/checkout' };
const chart = { starts: [0], series: { success: [1], client_errors: [0], server_errors: [0] } };
const opened = {
    id: 'a1',
    chart,
    rows: [
        { time: '2026-12-29T14:02:11.482000Z', status: 500, user: 'maria@acme.test', user_group: 'u1', duration: 1_310_000, execution: { id: 'e1', type: null, name: null } },
        { time: '2026-12-29T14:02:09.482000Z', status: 200, user: null, user_group: null, duration: 388_000, execution: null },
    ],
    total: 40_110,
};

async function render(props) {
    const html = await renderToString(
        createSSRApp({ render: () => h(AppOpenedGroup, { type: 'requests', row, period: { value: '7D', width: 21_600 }, ...props }) }),
    );

    return html.replace(/<!--.*?-->/g, '');
}

it('shows the chart, the latest events, and the way to all of them in the same period', async () => {
    const html = await render({ opened });
    const cells = html.match(/<tbody[^>]*>.*<\/tbody>/s)[0].replace(/<[^>]*>/g, '\n').split('\n').map((text) => text.trim()).filter(Boolean);

    expect(html).toContain('POST /checkout over the last 7 days').toContain('Latest requests');
    expect(html).toMatch(/<a href="\/environments\/abc\/requests\/a1\?period=7D"[^>]*>All 40,110 <span class="sr-only">requests of POST \/checkout over the last 7 days<\/span><\/a>/);
    expect([cells.slice(1, 4), cells.slice(5, 8)]).toEqual([
        ['500', 'maria@acme.test', '1.3 s'],
        ['200', 'Guest', '388 ms'],
    ]);
    expect(drawn).toMatchObject({ chart, width: 21_600 });
    expect(drawn.series.map(({ key }) => key)).toEqual(['success', 'client_errors', 'server_errors']);
});

it.each([
    ['nothing has arrived', { opened: undefined }, 'role="status"'],
    ['the answer is for another row', { opened: { ...opened, id: 'b2' } }, 'role="status"'],
    ['ClickHouse is unavailable', { opened: null }, 'cannot reach its event storage'],
    ['the request failed', { opened: undefined, hasFailed: true }, 'The request for these events failed.'],
    ['a later request failed', { opened: null, hasFailed: true }, 'The request for these events failed.'],
])('shows one state when %s', async (_, props, expected) => {
    const html = await render(props);
    const states = ['role="status"', 'cannot reach its event storage', 'The request for these events failed.', 'Latest requests'];

    expect(states.filter((state) => html.includes(state))).toEqual([expected]);
    expect(html.includes('Try again')).toBe(expected !== 'role="status"');
});

const executionLinks = (html) =>
    [...html.matchAll(/<a href="\/environments\/abc\/executions\/([^"]*)"[^>]*title="([^"]*)"[^>]*>([^<]*)</g)].map(([, ...parts]) => parts);

it('leads to each request, unless its id leads nowhere', async () => {
    expect(executionLinks(await render({ opened }))).toEqual([['e1?period=7D', 'What happened during this request', expect.any(String)]]);
});

it('leads to the user of each request, and a guest nowhere', async () => {
    const links = [...(await render({ opened })).matchAll(/<a href="([^"]*\/users\/[^"]*)"[^>]*title="([^"]*)"[^>]*>([^<]*)</g)];

    expect(links.map(([, ...parts]) => parts)).toEqual([['/environments/abc/users/u1?period=7D', 'maria@acme.test', 'maria@acme.test']]);
});

it('names what ran each query, and leads to it', async () => {
    const rows = [
        { id: 'e1', type: 'request', name: 'GET /orders' },
        { id: 'e2', type: null, name: null },
        null,
    ].map((execution) => ({ time: '2026-12-29T14:02:11.482000Z', connection: 'pgsql', duration: 3_100, execution }));
    const html = await render({
        type: 'queries',
        row: { id: 'a1', query: 'select 1', connection: 'pgsql' },
        opened: { id: 'a1', chart: { starts: [], series: {} }, rows, total: 3 },
    });

    expect(html).toContain('>Ran by<');
    expect(executionLinks(html)).toEqual([
        ['e1?period=7D', 'GET /orders', 'GET /orders'],
        ['e2?period=7D', 'What is known of it', 'Not recorded yet'],
    ]);
});

const time = '2026-12-29T14:02:11.482000Z';
const request = { id: 'e1', type: 'request', name: 'GET /orders' };

it.each([
    [
        'exceptions',
        { exception: 'RuntimeException', location: 'app/Cart.php:88' },
        { time, message: 'No stock', handled: 0, user: null, execution: request },
        'RuntimeException over the last 7 days', 'Latest exceptions', ['No stock', 'Unhandled', '–', 'GET /orders'], 'GET /orders',
    ],
    [
        'commands',
        { command: 'orders:export' },
        { time, outcome: 'failed', duration: 3_100, execution: { id: 'e1', type: null, name: null } },
        'orders:export over the last 7 days', 'Latest runs', ['Failed', '3.1 ms'], 'What happened during this run',
    ],
    [
        'scheduled-tasks',
        { task: 'orders:export', schedule: '0 3 * * *' },
        { time, outcome: 'skipped', duration: null, execution: { id: 'e1', type: null, name: null } },
        'orders:export over the last 7 days', 'Latest runs', ['Skipped', '–'], 'What happened during this run',
    ],
    [
        'mail',
        { mailable: '' },
        { time, duration: 3_100, execution: request },
        'Mail without a mailable over the last 7 days', 'Latest messages', ['GET /orders', '3.1 ms'], 'GET /orders',
    ],
    [
        'notifications',
        { notification: 'App\\Notifications\\Paid', channel: 'slack' },
        { time, duration: 3_100, execution: request },
        'App\\Notifications\\Paid over the last 7 days', 'Latest notifications', ['GET /orders', '3.1 ms'], 'GET /orders',
    ],
    [
        'cache',
        { key: 'cart:1' },
        { time, event: 'write_failed', execution: request },
        'cart:1 over the last 7 days', 'Latest events', ['Write failed', 'GET /orders'], 'GET /orders',
    ],
])('shows an event of %s, and leads to its execution', async (type, names, event, title, heading, cells, tooltip) => {
    const html = await render({
        type,
        row: { id: 'a1', ...names },
        opened: { id: 'a1', chart: { starts: [], series: {} }, rows: [event], total: 7 },
    });
    const shown = html.match(/<tbody[^>]*>.*<\/tbody>/s)[0].replace(/<[^>]*>/g, '\n').split('\n').map((text) => text.trim()).filter(Boolean);

    expect(html).toContain(title).toContain(heading).toContain(`href="/environments/abc/${type}/a1?period=7D"`);
    expect(shown.slice(1)).toEqual(cells);
    expect(executionLinks(html)).toEqual([['e1?period=7D', tooltip, expect.any(String)]]);
});

const noEvents = { id: 'a1', chart: { starts: [], series: {} }, rows: [], total: 0 };

it.each([
    ['requests', { method: 'GET', route: '/' }, ['Time', 'Status', 'User', 'Duration'], ['User'], ['Duration']],
    ['queries', { query: 'select 1' }, ['Time', 'Connection', 'Ran by', 'Duration'], ['Connection', 'Ran by'], ['Duration']],
    ['outgoing-requests', { host: 'a.test' }, ['Time', 'Status', 'Ran by', 'Duration'], ['Ran by'], ['Duration']],
    ['jobs', { job: 'App\\Sync', queue: '' }, ['Time', 'Outcome', 'Attempt', 'Queue', 'Duration'], ['Queue'], ['Attempt', 'Duration']],
    ['exceptions', { exception: 'E' }, ['Time', 'Message', 'State', 'User', 'Ran by'], ['Message', 'User', 'Ran by'], []],
    ['commands', { command: 'a' }, ['Time', 'Outcome', 'Duration'], [], ['Duration']],
    ['scheduled-tasks', { task: 'a' }, ['Time', 'Outcome', 'Duration'], [], ['Duration']],
    ['mail', { mailable: 'a' }, ['Time', 'Ran by', 'Duration'], ['Ran by'], ['Duration']],
    ['notifications', { notification: 'a', channel: '' }, ['Time', 'Ran by', 'Duration'], ['Ran by'], ['Duration']],
    ['cache', { key: 'a' }, ['Time', 'Event', 'Ran by'], ['Ran by'], []],
    ['users', { name: 'a' }, ['Time', 'Result', 'What', 'Duration'], ['What'], ['Duration']],
])('names every column of %s, and cuts only those that can be long', async (type, names, labels, long, right) => {
    const html = await render({ type, row: { id: 'a1', ...names }, opened: noEvents });
    const heads = [...html.matchAll(/<th [^>]*class="([^"]*)"[^>]*>([^<]*)</g)].map(([, classes, text]) => ({ classes, text: text.trim() }));

    expect(heads.map(({ text }) => text)).toEqual(labels);
    expect(heads.filter(({ classes }) => classes.includes('text-right')).map(({ text }) => text)).toEqual(right);
    expect(html.match(/grid-template-columns:([^;"]*)/)[1]).toBe(
        labels.map((label) => (long.includes(label) ? 'minmax(0, max-content)' : 'max-content')).join(' '),
    );
});

it('keeps the whole of a text that may be cut in its title', async () => {
    const message = 'No stock '.repeat(40);
    const html = await render({
        type: 'exceptions',
        row: { id: 'a1', exception: 'E' },
        opened: { ...noEvents, rows: [{ time, message, handled: true, user: null, execution: null }] },
    });

    expect(html).toContain(`title="${message}"`);
});

it.each([
    ['requests', 'w-[36%]'],
    ['commands', 'w-[46%]'],
    ['exceptions', 'w-[25%]'],
])('gives the chart of %s its width', async (type, width) => {
    const names = { exception: 'RuntimeException', location: 'a.php:1', command: 'orders:export' };

    expect(await render({ type, row: { ...row, ...names }, opened: { ...opened, rows: [] } })).toMatch(new RegExp(`class="${RegExp.escape(width)} `));
});

it('mixes the requests and exceptions of a user, and leads to the page of the user', async () => {
    const html = await render({
        type: 'users',
        row: { id: 'a1', name: 'Zoë', username: 'zoe@acme.test' },
        opened: {
            id: 'a1',
            chart: { starts: [], series: {} },
            rows: [
                { time, label: 'GET /cart', message: '', outcome: 500, duration: 3_100, execution: { id: 'e1' } },
                { time, label: 'App\\OutOfStock', message: 'No stock', outcome: 'handled', duration: null, execution: { id: 'e2' } },
            ],
            total: 7,
        },
    });
    const shown = html.match(/<tbody[^>]*>.*<\/tbody>/s)[0].replace(/<[^>]*>/g, '\n').split('\n').map((text) => text.trim()).filter(Boolean);

    expect(html).toContain('Zoë over the last 7 days').toContain('Latest requests and exceptions');
    expect(html).toMatch(/<a href="\/environments\/abc\/users\/a1\?period=7D"[^>]*>All 7 <span class="sr-only">requests and exceptions of Zoë over the last 7 days<\/span><\/a>/);
    expect([shown.slice(1, 4), shown.slice(5)]).toEqual([['500', 'GET /cart', '3.1 ms'], ['Handled', 'App\\OutOfStock', '–']]);
    expect(executionLinks(html)).toEqual([
        ['e1?period=7D', 'What happened during this request', expect.any(String)],
        ['e2?period=7D', 'What happened around this exception', expect.any(String)],
    ]);
});
