import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import Logs from './Logs.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: { on: () => () => {} },
    usePage: () => ({ url: '/logs' }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));
// A table with every row open.
vi.mock('@/Components/AppTable.vue', () => ({
    default: (_, { attrs, slots }) => attrs.rows.flatMap((row) => Object.values(slots).map((slot) => slot({ row }))),
}));

const render = (context) => {
    const row = {
        time: '2026-12-29T14:02:11.482000Z',
        level: 'error',
        message: '<img src=x>',
        context,
        execution_type: 'job',
        execution_name: 'ChargeCustomer',
    };
    const props = {
        period: { value: '24H', width: 3_600, now: 1_798_600_000 },
        periods: ['1H', '24H'],
        query: { search: '', sort: 'time', descending: true },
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
