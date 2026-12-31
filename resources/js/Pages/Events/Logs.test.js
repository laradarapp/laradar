import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import Logs from './Logs.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { on: () => () => {} },
    usePage: () => ({ url: '/logs', props: { environment: { uuid: 'abc' } } }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));
// A table with every row open.
vi.mock('@/Components/AppTable.vue', () => ({
    default: (_, { attrs, slots }) => attrs.rows.flatMap((row) => Object.values(slots).map((slot) => slot({ row }))),
}));

const render = (context, execution = ['job', 'App\\Jobs\\ChargeCustomer'], id = null, period = '24H') => {
    const row = {
        time: '2026-12-29T14:02:11.482000Z',
        level: 'error',
        message: '<img src=x>',
        context,
        execution: id,
        execution_type: execution[0],
        execution_name: execution[1],
    };
    const props = {
        period: { value: period, width: 3_600, now: 1_798_600_000 },
        periods: ['1H', '24H'],
        query: { search: '', sort: 'time', descending: true, open: null, level: null },
        levels: ['error', 'info'],
        summary: { events: 1 },
        chart: { starts: [], series: {} },
        table: { rows: [row], total: 1, page: 1, per_page: 25 },
    };

    return renderToString(createSSRApp({ render: () => h(Logs, props) }));
};

it('shows a context as text, never as HTML', async () => {
    const html = await render([
        { key: 'note', value: '<script>alert(1)</script>' },
        { key: 'card.number', value: '[redacted]' },
    ]);

    expect(html).toContain('&lt;script&gt;alert(1)&lt;/script&gt;').toContain('[redacted]').toContain('Job ChargeCustomer');
    expect(html).not.toContain('<script>');
    expect(html).not.toContain('<img');
});

it('tells a context that cannot be read from an empty one', async () => {
    expect(await render(null)).toContain('This context cannot be read.').not.toContain('no context');
    expect(await render([])).toContain('This line has no context.').not.toContain('cannot be read');
});

it.each([
    ['request', 'GET /orders', 'GET /orders', 'GET /orders'],
    ['job', 'App\\Jobs\\ChargeCustomer', 'Job ChargeCustomer', 'Job App\\Jobs\\ChargeCustomer'],
    ['command', 'orders:export', 'Command orders:export', 'Command orders:export'],
    ['scheduled_task', 'orders:export', 'Scheduled task orders:export', 'Scheduled task orders:export'],
    ['scheduled_task', '', 'Scheduled task', 'Scheduled task'],
    ['job', '', 'Job', 'Job'],
])('names a line of the %s "%s"', async (type, name, text, tooltip) => {
    expect(await render([], [type, name])).toMatch(new RegExp(`title="${RegExp.escape(tooltip)}">\\s*${RegExp.escape(text)}\\s*<`));
});

it('leads from an open line to its execution, in the same period', async () => {
    const links = (html) => [...html.matchAll(/<a href="([^"]*)"[^>]*>([^<]*)</g)].map(([, ...parts]) => parts).filter(([href]) => href.includes('executions'));

    expect(links(await render([], undefined, 'e1', '7D'))).toEqual([['/environments/abc/executions/e1?period=7D', 'Job App\\Jobs\\ChargeCustomer']]);

    // The name stays when the id leads nowhere.
    const html = await render([]);
    expect(links(html)).toEqual([]);
    expect(html).toMatch(/Written during<\/h3><p[^>]*>(<!--.*?-->)*Job App\\Jobs\\ChargeCustomer/);
});
