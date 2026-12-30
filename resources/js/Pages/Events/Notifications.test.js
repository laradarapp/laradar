import { expect, it, vi } from 'vitest';
import { renderEventPageHtml } from '@/testing/renderEventPage.js';
import Notifications from './Notifications.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: { on: () => () => {} },
    usePage: () => ({ url: '/notifications' }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

it('shows a channel that is a class in full in its tooltip', async () => {
    const row = {
        id: 'a',
        notification: 'App\\Notifications\\OrderShipped',
        channel: 'App\\Channels\\WarehousePrinterChannel',
        sent: 1,
        average: 1_000,
        p95: 1_000,
        last_sent: new Date().toISOString(),
    };
    const summary = { events: 1, previous: 0, groups: 1, average: 1_000, slowest: 1_000, p95: 1_000, p99: 1_000 };

    expect(await renderEventPageHtml(Notifications, summary, [row])).toContain('title="App\\Channels\\WarehousePrinterChannel"');
});
