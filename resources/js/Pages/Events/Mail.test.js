import { expect, it, vi } from 'vitest';
import { renderEventPage } from '@/testing/renderEventPage.js';
import Mail from './Mail.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: { on: () => () => {} },
    usePage: () => ({ url: '/mail' }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

it('says when mail was sent without a mailable', async () => {
    const row = { sent: 1, average: 1_000, p95: 1_000, last_sent: new Date().toISOString() };
    const summary = { events: 2, previous: 0, groups: 2, average: 1_000, slowest: 1_000, p95: 1_000, p99: 1_000 };
    const text = await renderEventPage(Mail, summary, [
        { id: 'a', mailable: 'App\\Mail\\ReceiptMail', ...row },
        { id: 'b', mailable: '', ...row },
    ]);

    expect(text).toContain('App\\Mail\\ReceiptMail\n1\n').toContain('No mailable\n1\n');
});
