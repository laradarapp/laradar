import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { afterEach, expect, it, vi } from 'vitest';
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

afterEach(() => vi.unstubAllEnvs());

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

it('has a label for every bar, inside the chart, with the recorded numbers', async () => {
    vi.stubEnv('TZ', 'UTC');
    const text = ({ tooltip }, dataIndex) => tooltip.formatter([{ dataIndex, value: 99 }]).replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();

    const { option } = await draw();
    expect(option.tooltip).toMatchObject({ trigger: 'axis', confine: true });
    expect(text(option, 0)).toBe('1 Jan, 00:00 to 01:00 1/2/3xx 1 5xx 1 Total 2');
    expect(text(option, 1)).toBe('1 Jan, 01:00 to now 1/2/3xx 0 5xx 0 Total 0');

    const withLine = (await draw({ line: { key: 'p95', label: 'p95 duration', colour: '--ink-muted' } })).option;
    expect(withLine.tooltip).toMatchObject({ trigger: 'axis', confine: true });
    expect(text(withLine, 0)).toBe('1 Jan, 00:00 to 01:00 1/2/3xx 1 5xx 1 Total 2 p95 duration 62 ms');
    expect(text(withLine, 1)).toBe('1 Jan, 01:00 to now 1/2/3xx 0 5xx 0 Total 0 p95 duration –');
});

it('has the numbers of every bar in a table too, with the name of each series', async () => {
    vi.stubEnv('TZ', 'UTC');
    const { html } = await draw({ line: { key: 'p95', label: 'p95 duration', colour: '--ink-muted' } });
    const rows = html.split('<tr').slice(1).map((row) => [...row.matchAll(/<t[hd][^>]*>([^<]*)</g)].map(([, text]) => text));

    expect(rows).toEqual([
        ['Time', '1/2/3xx', '5xx', 'Total', 'p95 duration'],
        ['1 Jan, 00:00 to 01:00', '1', '1', '2', '62 ms'],
        ['1 Jan, 01:00 to now', '0', '0', '0', '–'],
    ]);
});

it('has no table without bars', async () => {
    expect((await draw({ chart: { starts: [], series: { success: [], errors: [] } } })).html).not.toContain('<table');
});

it('gives a label no width until the chart has room for it, and always shows "now"', async () => {
    vi.stubEnv('TZ', 'UTC');
    const starts = Array.from({ length: 24 }, (_, hour) => hour * 3_600);
    const { html } = await draw({ chart: { starts, series: { success: starts, errors: starts } } });
    const labels = [...html.matchAll(/style="left:([\d.]+)%;max-width:calc\(\(100% - (\d+)px\) \* 1000\);?">\s*(\d\d:\d\d)/g)];

    expect(labels.map(([, left, , text]) => [left, text]).slice(0, 2)).toEqual([['0', '00:00'], ['12.5', '03:00']]);
    expect(labels).toHaveLength(8);
    expect(Number(labels[7][2])).toBeGreaterThan(Number(labels[6][2]));
    expect(html).toMatch(/<span class="absolute right-0"[^>]*>now</);
});
