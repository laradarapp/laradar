import { expect, it, vi } from 'vitest';
import { renderEventPage } from '@/testing/renderEventPage.js';
import ScheduledTasks from './ScheduledTasks.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: { on: () => () => {} },
    usePage: () => ({ url: '/scheduled-tasks' }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

const summary = { events: 4, previous: 4, timed: 0, processed: 1, skipped: 2, failed: 1, average: 0, p95: 0 };

it('knows no duration and no last run of a task that was only skipped', async () => {
    const text = await renderEventPage(ScheduledTasks, summary, [
        { id: 'a', task: 'orders:export', schedule: '* * * * *', processed: 0, skipped: 2, failed: 0, average: null, last_run: null },
    ]);

    expect(text).toContain('orders:export\n* * * * *\n0\n2\n0\n–\n–\n').toContain('Average duration\n–\np95 –\n');
});

it('counts runs without a duration, and measures the others', async () => {
    expect(await renderEventPage(ScheduledTasks, { ...summary, timed: 1, average: 2_000_000, p95: 3_000_000 })).toContain(
        ['Task runs', '4', 'The same as the day before', 'Processed', '1', '25.0% of runs', 'Skipped', '2', 'Still running or filtered out', 'Failed', '1', '25.0% of runs', 'Average duration', '2 s', 'p95 3 s'].join('\n'),
    );
});
