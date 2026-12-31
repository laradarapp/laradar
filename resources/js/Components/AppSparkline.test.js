import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import AppSparkline from './AppSparkline.vue';

const drawn = vi.hoisted(() => ({}));

vi.mock('vue-echarts', () => ({
    default: (_, { attrs }) => {
        drawn.option = attrs.option;

        return null;
    },
}));

it.each([
    [[0, 3, 12], 12],
    // Not in the middle, which would look like something.
    [[0, 0, 0], 1],
])('draws %j from zero to %i, and says what it shows', async (values, max) => {
    const html = await renderToString(createSSRApp({ render: () => h(AppSparkline, { values, spans: ['29 Dec (UTC)', '30 Dec (UTC)', 'Today so far'], label: 'Fifteen events' }) }));

    expect(drawn.option.yAxis).toMatchObject({ min: 0, max });
    expect(drawn.option.series[0].data).toEqual(values);
    expect(html).toContain('role="img" aria-label="Fifteen events"');
});

it('has a label for every point', async () => {
    const props = { values: [1, 1_234], spans: ['30 Dec (UTC)', 'Today so far'], label: '' };
    await renderToString(createSSRApp({ render: () => h(AppSparkline, props) }));
    const text = (dataIndex) => drawn.option.tooltip.formatter([{ dataIndex }]).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();

    expect([text(0), text(1)]).toEqual(['30 Dec (UTC) 1 event', 'Today so far 1,234 events']);
    expect(drawn.option.tooltip.position).toBeTypeOf('function');
});
