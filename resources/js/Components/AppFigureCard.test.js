import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import AppFigureCard from './AppFigureCard.vue';

vi.mock('@inertiajs/vue3', () => ({ Link: (props, { slots }) => h('a', props, slots.default()) }));
vi.mock('vue-echarts', () => ({ default: () => null }));

const props = {
    title: 'Requests per hour',
    chart: { starts: [0], series: { success: [1], errors: [0], p95: [62_000] } },
    width: 3_600,
    series: [
        { key: 'success', label: '1/2/3xx', colour: '--chart-bar' },
        { key: 'errors', label: '5xx', colour: '--error' },
    ],
};

const render = (changes = {}) => renderToString(createSSRApp({ render: () => h(AppFigureCard, { ...props, ...changes }) }));
/** The classes of the element with exactly this text. */
const classesOf = (html, text) => html.match(new RegExp(`class="([^"]*)"[^>]*>\\s*${RegExp.escape(text)}\\s*<`))[1];

it('shows the first figure large with its note in the tone, and the others with their value in it', async () => {
    const html = await render({
        figures: [
            { label: 'Requests', value: '1,062', note: '6.2% more', tone: 'warning' },
            { label: '5xx', value: '3', note: '0.3% of requests', tone: 'error' },
            { label: 'Groups', value: '7' },
        ],
    });

    expect(classesOf(html, '1,062')).toContain('text-[30px]').not.toContain('text-warning');
    expect(classesOf(html, '6.2% more')).toContain('text-warning');
    expect(classesOf(html, '3')).toContain('text-error').not.toContain('text-[30px]');
    expect(classesOf(html, '0.3% of requests')).toContain('text-ink-muted');
    expect(classesOf(html, '7')).not.toMatch(/text-(error|warning)/);
    expect(html.match(/<dd/g)).toHaveLength(5);
});

it('names every colour, also when there is only one, and that of the line', async () => {
    const legend = (html) => [...html.matchAll(/var\((--[\w-]+)\)[^>]*><\/span>\s*([^<]*?)\s*<\/li>/g)].map(([, colour, label]) => [colour, label]);

    expect(legend(await render({ series: props.series.slice(0, 1) }))).toEqual([['--chart-bar', '1/2/3xx']]);
    expect(legend(await render({ line: { key: 'p95', label: 'p95 duration', colour: '--ink-muted' } }))).toEqual([
        ['--chart-bar', '1/2/3xx'],
        ['--error', '5xx'],
        ['--ink-muted', 'p95 duration'],
    ]);
});

it('gives the chart the whole width without figures', async () => {
    const html = await render();

    expect(html).not.toMatch(/<dl|w-\[330px\]/);
    expect(html).toContain('aria-label="Requests per hour. 1/2/3xx 1, 5xx 0."');
});

it('says what is wrong, and leads there, only when something is', async () => {
    expect(await render()).not.toContain('View');

    const html = await render({ alert: { text: '3 server errors', href: '/environments/abc/requests', noun: 'requests' } });
    expect(html).toContain('3 server errors').toMatch(/<a href="\/environments\/abc\/requests"[^>]*>(<!--.*?-->)?View <span class="sr-only">requests</);
});
