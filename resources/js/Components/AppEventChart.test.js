import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import AppEventChart from './AppEventChart.vue';

const drawn = vi.hoisted(() => ({}));

vi.mock('vue-echarts', () => ({
    default: (_, { attrs }) => {
        drawn.option = attrs.option;

        return null;
    },
}));

const props = {
    title: 'Requests',
    chart: { starts: [0, 3_600], series: { success: [1, 0], errors: [1, 0], p95: [62_000, 0] } },
    width: 3_600,
    series: [
        { key: 'success', label: '1/2/3xx', colour: '--chart-bar' },
        { key: 'errors', label: '5xx', colour: '--error' },
    ],
};

async function draw(changes = {}) {
    const html = await renderToString(createSSRApp({ render: () => h(AppEventChart, { ...props, ...changes }) }));

    return { html, option: drawn.option };
}

it('draws only bars without a line', async () => {
    const { html, option } = await draw();

    expect(option.series.map(({ type }) => type)).toEqual(['bar', 'bar']);
    expect(option.grid).toEqual({ top: 4, right: 0, bottom: 0, left: 0 });
    expect(html).toContain('h-[180px]').not.toContain('p95');
    // The card around it has both.
    expect(html).not.toMatch(/<(h2|ul)/);
});

it('draws a line on axes of its own, below the bars', async () => {
    const { html, option } = await draw({ line: { key: 'p95', label: 'p95 duration', colour: '--accent' } });
    const [first, second, line] = option.series;

    expect([first.type, second.type, line.type]).toEqual(['bar', 'bar', 'line']);
    expect([first.yAxisIndex, line.xAxisIndex, line.yAxisIndex]).toEqual([undefined, 1, 1]);
    expect(option.xAxis[1].gridIndex).toBe(1);
    expect(option.yAxis[1]).toMatchObject({ gridIndex: 1, min: 0 });
    expect(line.data).toEqual([{ value: 62_000, symbol: 'circle' }, null]);
    expect(html).toContain('h-[232px]').toContain('Highest p95 duration 62 ms.');
});
