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
        { time: '2026-12-29T14:02:11.482000Z', status: 500, user: 'maria@acme.test', duration: 1_310_000, execution: { id: 'e1', type: null, name: null } },
        { time: '2026-12-29T14:02:09.482000Z', status: 200, user: null, duration: 388_000, execution: null },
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
    const cells = html.match(/<tbody>.*<\/tbody>/s)[0].replace(/<[^>]*>/g, '\n').split('\n').map((text) => text.trim()).filter(Boolean);

    expect(html).toContain('POST /checkout over the last 7 days').toContain('Latest requests');
    expect(html).toMatch(/<a href="\/environments\/abc\/requests\/a1\?period=7D"[^>]*>All 40,110<\/a>/);
    expect([cells.slice(1, 4), cells.slice(5, 8)]).toEqual([
        ['500', 'maria@acme.test', '1.3 s'],
        ['200', 'Guest', '388 ms'],
    ]);
    expect(drawn).toMatchObject({ chart, width: 21_600 });
    expect(drawn.series.map(({ key }) => key)).toEqual(['success', 'client_errors', 'server_errors']);
});

it.each([
    ['nothing has arrived', { opened: undefined }, 'Loading'],
    ['the answer is for another row', { opened: { ...opened, id: 'b2' } }, 'Loading'],
    ['ClickHouse is unavailable', { opened: null }, 'cannot reach its event storage'],
    ['the request failed', { opened: undefined, hasFailed: true }, 'The request for these events failed.'],
    ['a later request failed', { opened: null, hasFailed: true }, 'The request for these events failed.'],
])('shows one state when %s', async (_, props, expected) => {
    const html = await render(props);
    const states = ['Loading', 'cannot reach its event storage', 'The request for these events failed.', 'Latest requests'];

    expect(states.filter((state) => html.includes(state))).toEqual([expected]);
    expect(html.includes('Try again')).toBe(expected !== 'Loading');
});

const executionLinks = (html) =>
    [...html.matchAll(/<a href="\/environments\/abc\/executions\/([^"]*)"[^>]*title="([^"]*)"[^>]*>([^<]*)</g)].map(([, ...parts]) => parts);

it('leads to each request, unless its id leads nowhere', async () => {
    expect(executionLinks(await render({ opened }))).toEqual([['e1?period=7D', 'What happened during this request', expect.any(String)]]);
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
