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
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

const requests = { events: 0, previous: 0, server_errors: 0, average: 0, p95: 0 };
const exceptions = { events: 0, groups: 0, unhandled_groups: 0 };
const jobs = { events: 0, attempts: 0, failed: 0 };

function render(summary, table = {}) {
    const props = {
        environment: { uuid: 'abc' },
        period: { value: '7D', width: 21_600, now: 1_798_600_000 },
        periods: ['1H', '7D', '14D'],
        summary: { events: 1, requests, exceptions, jobs, ...summary },
        chart: { starts: [], series: {} },
        table: { exceptions: [], jobs: [], ...table },
    };

    return renderToString(createSSRApp({ render: () => h(Overview, props) }));
}

const text = (html) =>
    html
        .replace(/<!--.*?-->/g, '')
        .replace(/<[^>]*>/g, '\n')
        .replace(/\s*\n\s*/g, '\n');

it('compares the requests with those of the period before', async () => {
    const html = await render({
        requests: { events: 1_062, previous: 1_000, server_errors: 3, average: 84_000, p95: 312_000 },
        exceptions: { events: 9, groups: 3, unhandled_groups: 1 },
        jobs: { events: 5, attempts: 4, failed: 1 },
    });

    expect(text(html)).toContain(
        ['Requests', '1,062', '6.2% more than the 7 days before', 'Server errors', '3', '0.3% of requests', 'Average duration', '84 ms', 'p95 312 ms', 'Exceptions', '9', '3 groups, 1 unhandled', 'Failed jobs', '1', 'of 4 attempts'].join('\n'),
    );
});

it('leads to the pages in the same period', async () => {
    const html = await render({ exceptions: { events: 9, groups: 3, unhandled_groups: 1 } });

    expect(html).toContain('href="/environments/abc/exceptions?period=7D"').toContain('All 3 groups');
    expect(html).toContain('href="/environments/abc/jobs?period=7D"').toContain('All jobs');
});

it('is not empty while the only event is a queued job', async () => {
    const row = { id: 'a', job: 'App\\Jobs\\ChargeCustomer', queue: 'payments', total: 0, processed: 0, released: 0, failed: 0, average: null };
    const html = await render({ jobs: { events: 1, attempts: 0, failed: 0 } }, { jobs: [row] });

    expect(text(html)).toContain('\nChargeCustomer\nqueue\npayments\n0\nattempts,\n0\nfailed, average\n–\n');
    expect(text(html)).toContain('No exceptions in this period.').toContain('Average duration\n–\np95 –\n').not.toContain('µs');
    expect(html).toContain('title="App\\Jobs\\ChargeCustomer, queue payments"').toContain('aria-label="Never tried"').not.toMatch(/bg-(ok|warning|error)/);
});

it('is empty without requests, exceptions and jobs', async () => {
    expect(await render({ events: 0 })).toContain('No requests, exceptions or jobs in the last 7 days');
});

it('draws the attempts of a job by how they ended, and says the same', async () => {
    const job = (id, processed, released, failed) => ({
        id, job: 'App\\Jobs\\ChargeCustomer', processed, released, failed, total: processed + released + failed, average: 1_000,
    });
    const html = await render({}, { jobs: [job('a', 99_998, 1, 1), job('b', 0, 3, 0), job('c', 4, 0, 0)] });
    const bars = [...html.matchAll(/role="img" aria-label="([^"]+)">(.*?)<\/span><!--\]--><\/span>/g)].map(([, label, parts]) => [
        label,
        [...parts.matchAll(/class="bg-(\w+) min-w-0\.5[^"]*" style="flex-grow:(\d+)/g)].map(([, colour, share]) => `${colour} ${share}`),
    ]);

    expect(bars).toEqual([
        ['1 failed, 1 released, 99,998 processed', ['error 1', 'warning 1', 'ok 99998']],
        ['3 released', ['warning 3']],
        ['4 processed', ['ok 4']],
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
