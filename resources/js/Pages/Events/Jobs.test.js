import { expect, it, vi } from 'vitest';
import { renderEventPage, renderEventPageHtml } from '@/testing/renderEventPage.js';
import Jobs from './Jobs.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: { on: () => () => {} },
    usePage: () => ({ url: '/jobs' }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

const none = { attempts: 0, processed: 0, released: 0, failed: 0, average: 0, p95: 0 };

it('knows no duration while jobs are only queued', async () => {
    const text = await renderEventPage(Jobs, { events: 3, queued: 3, previous: 0, ...none }, [
        { id: 'a', job: 'App\\Jobs\\SyncInventory', queue: 'default', queued: 3, total: 0, ...none, average: null, p95: null },
    ]);

    expect(text).toContain('Average duration\n–\np95 –\n').toContain('of 0 attempts').not.toContain('µs');
    expect(text).toMatch(/App\\Jobs\\SyncInventory\ndefault\n3\n0\n0\n0\n0\n–\n–\n/);
});

it('measures attempts, and shares them out', async () => {
    const summary = { events: 7, queued: 3, previous: 2, attempts: 4, processed: 2, released: 1, failed: 1, average: 2_000_000, p95: 3_000_000 };

    expect(await renderEventPage(Jobs, summary)).toContain(
        ['Queued', '3', '50.0% more than the day before', 'Processed', '2', 'of 4 attempts', 'Released', '1', 'Put back to retry', 'Failed', '1', '25.0% of attempts', 'Average duration', '2 s', 'p95 3 s'].join('\n'),
    );
});

it('shows a queue name in full in its tooltip', async () => {
    const queue = 'a-queue-with-a-name-that-is-cut-off';
    const row = { id: 'a', job: 'App\\Jobs\\SyncInventory', queue, queued: 0, total: 0, ...none, average: null, p95: null };

    expect(await renderEventPageHtml(Jobs, { events: 1, queued: 1, previous: 0, ...none }, [row])).toContain(`title="${queue}"`);
});
