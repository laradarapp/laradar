import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import Overview from './Overview.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { on: () => () => {} },
    usePage: () => ({ url: '/environments/abc/overview?period=7D', props: { environment: { uuid: 'abc' } } }),
}));
const charts = vi.hoisted(() => []);
vi.mock('@/Components/AppEventChart.vue', () => ({ default: (_, { attrs }) => (charts.push(attrs), null) }));

const requests = { events: 0, previous: 0, success: 0, client_errors: 0, server_errors: 0, average: 0, p95: 0 };
const exceptions = { events: 0, groups: 0, unhandled: 0, unhandled_groups: 0, users: 0 };
const jobs = { events: 0, attempts: 0, processed: 0, released: 0, failed: 0 };
const chart = {
    requests: { starts: [0, 21_600], series: { success: [5, 6], client_errors: [0, 0], server_errors: [0, 1], p95: [1_000, 0] } },
    exceptions: { starts: [0, 21_600], series: { handled: [1, 2], unhandled: [4, 0] } },
    jobs: { starts: [0, 21_600], series: { processed: [2, 0], released: [0, 0], failed: [0, 0] } },
};

function render(summary, table = {}) {
    const props = {
        environment: { uuid: 'abc' },
        period: { value: '7D', width: 21_600, now: 1_798_600_000 },
        periods: ['1H', '7D', '14D'],
        summary: { events: 1, requests, exceptions, jobs, ...summary },
        chart,
        table: { exceptions: [], jobs: [], ...table },
    };

    return renderToString(createSSRApp({ render: () => h(Overview, props) }));
}

const text = (html) =>
    html
        .replace(/<!--.*?-->/g, '')
        .replace(/<[^>]*>/g, '\n')
        .replace(/\s*\n\s*/g, '\n');

it('has a card for requests, exceptions and jobs, each with its figures', async () => {
    const html = text(
        await render({
            requests: { events: 1_062, previous: 1_000, success: 1_013, client_errors: 46, server_errors: 3, average: 84_000, p95: 312_000 },
            exceptions: { events: 9, groups: 3, unhandled: 4, unhandled_groups: 1, users: 2 },
            jobs: { events: 105, attempts: 100, processed: 97, released: 1, failed: 2 },
        }),
    );

    expect(html).toContain(
        [
            ...['\nActivity', '1/2/3xx', '4xx', '5xx', 'p95 duration'],
            ...['Requests', '1,062', '6.2% more than the 7 days before'],
            ...['1/2/3xx', '1,013', '95.4% of requests'],
            ...['4xx', '46', '4.3% of requests'],
            ...['5xx', '3', '0.3% of requests'],
            ...['Average duration', '84 ms', 'p95 312 ms'],
            ...['3 server errors over the last 7 days', 'View', 'requests'],
            ...['Exceptions', 'Occurrences'],
            ...['Occurrences', '9'],
            ...['Groups', '3', '1 unhandled'],
            ...['Unhandled', '4'],
            ...['Users affected', '2'],
            ...['Jobs', 'Processed', 'Released', 'Failed'],
            ...['Attempts', '100'],
            ...['Processed', '97', '97.0% of attempts'],
            ...['Released', '1', '1.0% of attempts'],
            ...['Failed', '2', '2.0% of attempts'],
            ...['2 failed jobs over the last 7 days', 'View', 'jobs\n'],
        ].join('\n'),
    );
});

it('warns of a single server error or failed job, and of none', async () => {
    const one = await render({ requests: { ...requests, events: 1, server_errors: 1 }, jobs: { ...jobs, attempts: 1, failed: 1 } });

    expect(text(one)).toContain('\n1 server error over the last 7 days\n').toContain('\n1 failed job over the last 7 days\n');
    expect(one).toMatch(/href="\/environments\/abc\/requests\?period=7D"[^>]*>(<!--.*?-->)?View/);
    expect(one).toMatch(/href="\/environments\/abc\/jobs\?period=7D"[^>]*>(<!--.*?-->)?View/);
    expect(text(await render({}))).not.toContain('View');
});

it('draws the chart of each page, and all exceptions as one', async () => {
    charts.length = 0;
    await render({});

    expect(charts.map(({ title, chart: { series } }) => [title, series])).toEqual([
        ['Activity', chart.requests.series],
        ['Exceptions', { total: [5, 2] }],
        ['Jobs', chart.jobs.series],
    ]);
    expect(charts.map(({ line }) => line?.key)).toEqual(['p95', undefined, undefined]);
});

it('leads to the pages in the same period', async () => {
    const html = await render({ exceptions: { ...exceptions, events: 9, groups: 3 } });

    expect(html).toContain('href="/environments/abc/exceptions?period=7D"').toContain('All 3 groups');
    expect(html).toContain('href="/environments/abc/jobs?period=7D"').toContain('All jobs');
});

it('is not empty while the only event is a queued job', async () => {
    const row = { id: 'a', job: 'App\\Jobs\\ChargeCustomer', queue: 'payments', total: 0, processed: 0, released: 0, failed: 0, average: null };
    const html = await render({ jobs: { ...jobs, events: 1 } }, { jobs: [row] });

    expect(text(html)).toContain('\nChargeCustomer\nqueue\npayments\n0\nattempts,\n0\nfailed, average\n–\n');
    expect(text(html)).toContain('No exceptions in this period.').toContain('Average duration\n–\np95 –\n').not.toContain('µs');
    expect(html).toContain('title="App\\Jobs\\ChargeCustomer, queue payments"').toContain('title="Never tried"').not.toMatch(/bg-(chart-bar|warning|error) min-w/);
});

it('is empty without requests, exceptions and jobs', async () => {
    expect(await render({ events: 0 })).toContain('No requests, exceptions or jobs in the last 7 days');
});

it('draws the attempts of a job by how they ended, and says the same', async () => {
    const job = (id, processed, released, failed) => ({
        id, job: 'App\\Jobs\\ChargeCustomer', processed, released, failed, total: processed + released + failed, average: 1_000,
    });
    const html = await render({}, { jobs: [job('a', 99_998, 1, 1), job('b', 0, 3, 0), job('c', 4, 0, 0)] });
    const bars = [...html.matchAll(/role="img" aria-label="([^"]+)" title="\1">(.*?)<\/span><!--\]--><\/span>/g)].map(([, label, parts]) => [
        label,
        [...parts.matchAll(/class="bg-([\w-]+) min-w-0\.5[^"]*" style="flex-grow:(\d+)/g)].map(([, colour, share]) => `${colour} ${share}`),
    ]);

    expect(bars).toEqual([
        ['99,998 processed, 1 released, 1 failed, 100,000 in all', ['error 1', 'warning 1', 'chart-bar 99998']],
        ['3 released', ['warning 3']],
        ['4 processed', ['chart-bar 4']],
    ]);
});

it('tells two jobs of the same name apart', async () => {
    const job = (id, name, queue) => ({ id, job: name, queue, processed: 1, released: 0, failed: 0, total: 1, average: 1_000 });
    const html = await render({}, {
        jobs: [job('a', 'App\\Jobs\\Sync', 'default'), job('b', 'App\\Jobs\\Sync', 'mail'), job('c', 'Shop\\Jobs\\Sync', 'default')],
    });

    expect(text(html).match(/Sync\nqueue\n\w+/g)).toEqual(['Sync\nqueue\ndefault', 'Sync\nqueue\nmail', 'Sync\nqueue\ndefault']);
    expect([...html.matchAll(/title="([^"]+, queue [^"]+)"/g)].map(([, title]) => title)).toEqual([
        'App\\Jobs\\Sync, queue default',
        'App\\Jobs\\Sync, queue mail',
        'Shop\\Jobs\\Sync, queue default',
    ]);
});

it('gives the numbers of every job the same width, however large they are', async () => {
    const job = (id, count) => ({ id, job: 'Sync', queue: 'default', processed: 0, released: 0, failed: count, total: count, average: 1 });
    const html = await render({}, { jobs: [job('a', 3), job('b', 1_234_567)] });
    const widths = [...html.matchAll(/class="([^"]*)"[^>]*>\s*(3|1,234,567)</g)].map(([, classes]) => classes.match(/\S*w-\S+/g));

    expect(widths).toEqual(Array(4).fill(['w-[66px]']));
});
