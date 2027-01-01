import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import Group from './Group.vue';

const shared = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { on: () => () => {} },
    usePage: () => ({ url: shared.url, props: { environment: { uuid: 'abc' } } }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

const durations = { average: 84_000, slowest: 9_400_000, p95: 312_000, p99: 1_400_000 };
const responses = { events: 60, previous: 0, success: 50, client_errors: 6, server_errors: 4, ...durations };
const time = '2026-12-29T14:02:11.482000Z';

const types = {
    requests: { group: { method: 'POST', route: '/checkout' }, summary: responses, row: { time, status: 500, user: null, duration: 1_310_000, execution: { id: 'e1', type: null, name: null } } },
    queries: {
        group: { query: 'select *\nfrom "orders"', connection: 'pgsql' },
        summary: { events: 60, previous: 0, total_time: 89_000_000, groups: 1, ...durations },
        row: { time, connection: 'pgsql', duration: 3_100, execution: { id: 'e1', type: 'job', name: 'App\\Jobs\\Charge' } },
    },
    'outgoing-requests': { group: { host: 'api.example.com' }, summary: responses, row: { time, status: 0, duration: 3_100, execution: { id: 'e1', type: null, name: null } } },
    jobs: {
        group: { job: 'App\\Jobs\\Charge', queue: 'payments' },
        summary: { events: 60, queued: 30, previous: 0, attempts: 30, processed: 28, released: 1, failed: 1, average: 1, p95: 1 },
        row: { time, outcome: 'queued', queue: 'payments', duration: null, execution: { id: 'e1', type: null, name: null } },
    },
    exceptions: {
        group: { exception: 'RuntimeException', location: 'app/Http/Controllers/CheckoutController.php:88' },
        summary: { events: 60, previous: 0, groups: 1, unhandled: 50, unhandled_groups: 1, handled: 10, users: 3 },
        row: { time, message: 'No stock "left"', handled: 0, user: null, execution: { id: 'e1', type: 'job', name: 'App\\Jobs\\Charge' } },
    },
    commands: {
        group: { command: 'orders:export' },
        summary: { events: 60, previous: 0, successful: 58, failed: 2, ...durations },
        row: { time, outcome: 'failed', duration: 3_100, execution: { id: 'e1', type: null, name: null } },
    },
    'scheduled-tasks': {
        group: { task: 'orders:export', schedule: '0 3 * * *' },
        summary: { events: 60, previous: 0, timed: 0, processed: 60, skipped: 0, failed: 0, average: 0, p95: 0 },
        row: { time, outcome: 'processed_untimed', duration: null, execution: { id: 'e1', type: null, name: null } },
    },
    mail: {
        group: { mailable: '' },
        summary: { events: 60, previous: 0, groups: 1, ...durations },
        row: { time, duration: 3_100, execution: { id: 'e1', type: 'request', name: 'GET /orders' } },
    },
    notifications: {
        group: { notification: 'App\\Notifications\\Paid', channel: 'slack' },
        summary: { events: 60, previous: 0, groups: 1, ...durations },
        row: { time, duration: 3_100, execution: { id: 'e1', type: 'request', name: 'GET /orders' } },
    },
    cache: {
        group: { key: 'cart:1' },
        summary: { events: 60, reads: 40, previous: 0, hits: 30, misses: 10, writes: 20, deletes: 0, groups: 1 },
        row: { time, event: 'miss', execution: { id: 'e1', type: 'command', name: 'orders:export' } },
    },
};

async function render(type, changes = {}) {
    const { group, summary, row } = types[type];
    shared.url = `/environments/abc/${type}/123?period=7D&sort=duration&page=2`;
    const html = await renderToString(
        createSSRApp({
            render: () =>
                h(Group, {
                    type,
                    period: { value: '7D', width: 21_600, now: 1_798_600_000 },
                    periods: ['1H', '24H', '7D'],
                    query: { sort: 'time', descending: true },
                    group,
                    summary,
                    chart: { starts: [], series: {} },
                    table: { rows: [row], total: 60, page: 1, last_page: 2, per_page: 50 },
                    ...changes,
                }),
        }),
    );

    return html.replace(/<!--.*?-->/g, '').replaceAll('&quot;', '"');
}

const title = (html) => html.match(/<h1[^>]*>([^<]*)</)[1];
const disabled = (html) => [...html.matchAll(/<button([^>]*)>\s*(Previous|Next)/g)].filter(([, attributes]) => / aria-disabled="true"/.test(attributes)).map(([, , text]) => text);

it.each([
    ['requests', 'POST /checkout', null, '60 requests', ['500', 'Guest', '1.3 s']],
    ['queries', 'select *\nfrom "orders"', 'pgsql', '60 queries', ['pgsql', '3.1 ms']],
    ['outgoing-requests', 'api.example.com', null, '60 requests', ['Failed', '3.1 ms']],
    ['jobs', 'App\\Jobs\\Charge', 'payments queue', '60 events', ['Queued', 'payments', '–']],
    ['exceptions', 'RuntimeException', null, '60 exceptions', ['No stock "left"', 'Unhandled', '–', 'Job Charge']],
    ['commands', 'orders:export', null, '60 runs', ['Failed', '3.1 ms']],
    ['scheduled-tasks', 'orders:export', '0 3 * * *', '60 runs', ['Processed in the background', '–']],
    ['mail', 'Mail without a mailable', null, '60 messages', ['GET /orders', '3.1 ms']],
    ['notifications', 'App\\Notifications\\Paid', 'slack channel', '60 notifications', ['GET /orders', '3.1 ms']],
    ['cache', 'cart:1', null, '60 events', ['Miss', 'Command orders:export']],
])('shows a group of %s with its name, period, count and events', async (type, name, addition, count, cells) => {
    const html = await render(type);

    expect(title(html)).toBe(name);
    // The period stays, and what else defines the group stands beside it.
    expect(html).toMatch(new RegExp(`Last 7 days, to \\d\\d:\\d\\d today${addition ? ` · ${RegExp.escape(addition)}` : ''}</p>`));
    // The way back keeps the period, and nothing else.
    expect(html).toContain(`href="/environments/abc/${type}?period=7D"`).toContain(count);
    const row = html.match(/<tbody[^>]*>.*?<\/tbody>/s)[0].replace(/<[^>]*>/g, '\n');
    cells.forEach((cell) => expect(row).toMatch(new RegExp(`\\n\\s*${RegExp.escape(cell)}\\s*\\n`)));
    expect(html).not.toContain('type="search"');
});

it('shows the whole statement of a query, without what only several queries have', async () => {
    const html = await render('queries');

    expect(html).toMatch(/<pre[^>]*>select \*\nfrom "orders"<\/pre>/);
    expect(html).toContain('Total time').not.toContain('Distinct queries').not.toContain('Across all connections');
});

it('shows where an exception was thrown, whole, and each message in its tooltip', async () => {
    const html = await render('exceptions');

    expect(html).toMatch(/<pre[^>]*role="region" aria-label="Thrown in"[^>]*>app\/Http\/Controllers\/CheckoutController\.php:88<\/pre>/);
    expect(html).toContain('title="No stock "left""').not.toContain('In 1 group');
});

it.each(Object.keys(types).filter((type) => !['queries', 'exceptions'].includes(type)))('has no such box for %s', async (type) => {
    expect(await render(type)).not.toContain('<pre');
});

it.each([
    ['exceptions', 'Groups'],
    ['mail', 'Mailables'],
    ['notifications', 'Notification types'],
    ['cache', 'Distinct keys'],
])('leaves out of %s how many groups there are', async (type, label) => {
    expect(await render(type)).not.toContain(label);
});

it.each([
    ['requests', 'Route'],
    ['queries', 'Query'],
    ['outgoing-requests', 'Host'],
    ['jobs', 'Job'],
    ['exceptions', 'Exception'],
    ['commands', 'Command'],
    ['scheduled-tasks', 'Task'],
    ['mail', 'Mailable'],
    ['notifications', 'Notification'],
    ['cache', 'Key'],
])('has a title for %s without a name', async (type, fallback) => {
    const nothing = { summary: undefined, chart: undefined, table: undefined, group: undefined };
    const loading = await render(type, nothing);
    expect(title(loading)).toBe(fallback);
    expect(loading).toContain('role="status"');

    const unknown = await render(type, { group: null, summary: { ...types[type].summary, events: 0 }, table: { rows: [], total: 0, page: 1, last_page: 1, per_page: 50 } });
    expect(title(unknown)).toBe(fallback);
    expect(unknown).toContain(`Nothing is stored for this ${fallback.toLowerCase()}`).not.toContain('in the last 7 days');

    const unavailable = await render(type, { summary: null, chart: null, table: null, group: null });
    expect(unavailable).toContain('data is unavailable').not.toContain('Nothing is stored');
});

it('says that a known group has no events in the period', async () => {
    const html = await render('requests', { summary: { ...responses, events: 0 } });

    expect(title(html)).toBe('POST /checkout');
    expect(html).toContain('No requests to this route in the last 7 days').not.toContain('Nothing is stored');
});

it('says how far the pages reach, and ends there', async () => {
    const table = { rows: [types.requests.row], total: 1_204_331, page: 20_000, last_page: 20_000, per_page: 50 };
    const last = await render('requests', { table });
    expect(last).toContain('Showing the first 1,000,000 of 1,204,331');
    expect(disabled(last)).toEqual(['Next']);
    expect(disabled(await render('requests', { table: { ...table, page: 19_999 } }))).toEqual([]);

    // A smaller group ends with its events.
    const smaller = await render('requests', { table: { ...table, total: 60, page: 2, last_page: 2 } });
    expect(smaller).toContain('60 requests').not.toContain('Showing the first');
    expect(disabled(smaller)).toEqual(['Next']);
    expect(disabled(await render('requests'))).toEqual(['Previous']);
});

it.each([
    ['requests', 'What happened during this request', /^\d+ \w+ \d\d:02:11\.482$/],
    ['queries', 'Job App\\Jobs\\Charge', /^Job Charge$/],
    ['outgoing-requests', 'What is known of it', /^Not recorded yet$/],
    ['jobs', 'What queued this job', /^\d+ \w+ \d\d:02:11\.482$/],
    ['exceptions', 'Job App\\Jobs\\Charge', /^Job Charge$/],
    ['commands', 'What happened during this run', /^\d+ \w+ \d\d:02:11\.482$/],
    ['scheduled-tasks', 'What happened during this run, which ended then', /^\d+ \w+ \d\d:02:11\.482$/],
    ['mail', 'GET /orders', /^GET \/orders$/],
    ['notifications', 'GET /orders', /^GET \/orders$/],
    ['cache', 'Command orders:export', /^Command orders:export$/],
])('leads from an event of %s to its execution, unless the id leads nowhere', async (type, tooltip, text) => {
    const links = (html) => [...html.matchAll(/<a href="([^"]*\/executions\/[^"]*)"[^>]*title="([^"]*)"[^>]*>([^<]*)</g)].map(([, ...parts]) => parts);

    expect(links(await render(type))).toEqual([['/environments/abc/executions/e1?period=7D', tooltip, expect.stringMatching(text)]]);

    const table = { rows: [{ ...types[type].row, execution: null }], total: 1, page: 1, last_page: 1, per_page: 50 };
    expect(links(await render(type, { table }))).toEqual([]);
});

it.each(['requests', 'exceptions'])('leads from the user of one of the %s to their page, unless it is a guest', async (type) => {
    const links = (html) => [...html.matchAll(/<a href="([^"]*\/users\/[^"]*)"[^>]*>([^<]*)</g)].map(([, ...parts]) => parts);
    const table = { rows: [{ ...types[type].row, user: 'zoe@acme.test', user_group: 'u1' }], total: 1, page: 1, last_page: 1, per_page: 50 };

    expect(links(await render(type, { table }))).toEqual([['/environments/abc/users/u1?period=7D', 'zoe@acme.test']]);
    expect(links(await render(type))).toEqual([]);
});

const callers = {
    rows: [
        { type: 'job', name: 'App\\Jobs\\Import', group: 'j1', total: 1_204, total_time: 9_400_000, average: 7_800 },
        { type: 'request', name: 'GET /orders', group: null, total: 3, total_time: 3_000, average: 1_000 },
        { type: 'request', name: '', group: null, total: 2, total_time: 2_000, average: 1_000 },
        { type: null, name: '', group: null, total: 1, total_time: 900, average: 900 },
    ],
    total: 312,
};
const work = { rows: [{ group: 'q1', label: 'select "a"', detail: 'pgsql', total: 7, total_time: 14_000, average: 2_000 }], total: 1 };

/** The text of the table or card with this heading, by line. */
function section(html, heading) {
    const [, rest] = html.split(new RegExp(`<h2[^>]*>${heading}`));

    return rest
        ?.split('<h2')[0]
        .replace(/<[^>]*>/g, '\n')
        .replace(/\s*\n\s*/g, '\n');
}

it.each(['queries', 'outgoing-requests', 'mail', 'notifications'])('shows what ran %s, with their time', async (type) => {
    const html = await render(type, { callers });
    const text = section(html, 'Ran by<');

    expect(text).toContain('\n4 of 312\n').toContain('\nTotal time\n');
    expect(text).toContain('\nJob\nImport\n1,204\n9.4 s\n7.8 ms\n');
    expect(text).toContain('\nRequest\nGET /orders\n3\n').toContain('\nRequest\nRequests without a route\n2\n');
    expect(text).toContain('\n–\nNot recorded\n1\n');
    // Only what is known leads anywhere, and in the same period.
    expect(html).toMatch(/<a[^>]*href="\/environments\/abc\/jobs\/j1\?period=7D"[^>]*title="App\\Jobs\\Import"/);
    expect(html).not.toContain('/requests/null').not.toContain('it ran<').not.toContain('it made<');
});

it.each(['exceptions', 'cache'])('shows what ran %s without a time, which they do not have', async (type) => {
    const rows = callers.rows.map((row) => ({ ...row, total_time: null, average: null }));
    const text = section(await render(type, { callers: { rows, total: 4 } }), 'Ran by<');

    expect(text).toContain('\nJob\nImport\n1,204\nRequest\n').toContain('\n4 callers\n').not.toContain('Total time');
});

it.each([
    ['requests', 'Covers this route on all of its domains.'],
    ['jobs', 'Covers this job on all of its queues.'],
    ['commands', null],
    ['scheduled-tasks', 'Covers this task on all of its schedules.'],
])('shows what %s ran', async (type, note) => {
    const requests = { rows: [{ ...work.rows[0], group: 'h1', label: 'a.example.com', detail: '' }], total: 1 };
    const html = await render(type, { queries: work, outgoing_requests: requests });

    expect(section(html, 'Queries it ran')).toContain('\nselect "a"\npgsql\n7\n14 ms\n2 ms\n').toContain('\n1 query\n');
    expect(section(html, 'Outgoing requests it made')).toContain('\na.example.com\n7\n14 ms\n2 ms\n').toContain('\n1 host\n');
    expect(html).toContain('/environments/abc/queries/q1?period=7D').toContain('/environments/abc/outgoing-requests/h1?period=7D');
    expect(html.split('Covers ').length - 1).toBe(note ? 2 : 0);
    expect(html).toContain(note ?? '').not.toContain('Ran by<');
});

it('says what the group without a route covers', async () => {
    const html = await render('requests', { group: { method: 'GET', route: '' }, queries: work, outgoing_requests: work });

    expect(html).toContain('Covers unmatched requests of every method, and what was recorded before a route was known.');
});

it('says so when nothing ran, loads apart from the figures, and is unavailable alone', async () => {
    const html = await render('commands', { queries: { rows: [], total: 0 }, outgoing_requests: null });

    expect(section(html, 'Queries it ran')).toContain('Events stored by an older laradar-beacon do not say what ran them.');
    expect(html).toContain('Outgoing requests it made: unavailable').toContain('Try again').toContain('All runs<');

    const loading = await render('queries');
    expect(loading).toMatch(/Ran by<\/h2><div[^>]*role="status"/);
    expect(loading).toContain('All queries<');
});
