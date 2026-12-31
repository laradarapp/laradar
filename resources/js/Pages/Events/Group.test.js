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
const disabled = (html) => [...html.matchAll(/<button([^>]*)>\s*(Previous|Next)/g)].filter(([, attributes]) => / disabled(?!:)/.test(attributes)).map(([, , text]) => text);

it.each([
    ['requests', 'POST /checkout', null, '60 requests', ['500', 'Guest', '1.3 s']],
    ['queries', 'select *\nfrom "orders"', 'pgsql', '60 queries', ['pgsql', '3.1 ms']],
    ['outgoing-requests', 'api.example.com', null, '60 requests', ['Failed', '3.1 ms']],
    ['jobs', 'App\\Jobs\\Charge', 'payments queue', '60 events', ['Queued', 'payments', '–']],
])('shows a group of %s with its name, period, count and events', async (type, name, addition, count, cells) => {
    const html = await render(type);

    expect(title(html)).toBe(name);
    // The period stays, and what else defines the group stands beside it.
    expect(html).toMatch(new RegExp(`Last 7 days, to \\d\\d:\\d\\d today${addition ? ` · ${addition}` : ''}</p>`));
    // The way back keeps the period, and nothing else.
    expect(html).toContain(`href="/environments/abc/${type}?period=7D"`).toContain(count);
    const row = html.match(/<tbody>.*?<\/tbody>/s)[0].replace(/<[^>]*>/g, '\n');
    cells.forEach((cell) => expect(row).toMatch(new RegExp(`\\n\\s*${RegExp.escape(cell)}\\s*\\n`)));
    expect(html).not.toContain('type="search"');
});

it('shows the whole statement of a query, without what only several queries have', async () => {
    const html = await render('queries');

    expect(html).toMatch(/<pre[^>]*>select \*\nfrom "orders"<\/pre>/);
    expect(html).toContain('Total time').not.toContain('Distinct queries').not.toContain('Across all connections');
    expect(await render('requests')).not.toContain('<pre');
});

it.each([
    ['requests', 'Route'],
    ['queries', 'Query'],
    ['outgoing-requests', 'Host'],
    ['jobs', 'Job'],
])('has a title for %s without a name', async (type, fallback) => {
    const nothing = { summary: undefined, chart: undefined, table: undefined, group: undefined };
    const loading = await render(type, nothing);
    expect(title(loading)).toBe(fallback);
    expect(loading).toContain('Loading');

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
])('leads from an event of %s to its execution, unless the id leads nowhere', async (type, tooltip, text) => {
    const links = (html) => [...html.matchAll(/<a href="([^"]*\/executions\/[^"]*)"[^>]*title="([^"]*)"[^>]*>([^<]*)</g)].map(([, ...parts]) => parts);

    expect(links(await render(type))).toEqual([['/environments/abc/executions/e1?period=7D', tooltip, expect.stringMatching(text)]]);

    const table = { rows: [{ ...types[type].row, execution: null }], total: 1, page: 1, last_page: 1, per_page: 50 };
    expect(links(await render(type, { table }))).toEqual([]);
});
