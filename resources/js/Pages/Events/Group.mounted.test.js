// @vitest-environment mounted
import { nextTick, reactive } from 'vue';
import { expect, it, vi } from 'vitest';
import { mount } from '../../testing/mount.js';
import Group from './Group.vue';

const { listeners } = vi.hoisted(() => ({ listeners: { start: new Set(), finish: new Set() } }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: {
        on(event, listener) {
            listeners[event].add(listener);

            return () => listeners[event].delete(listener);
        },
    },
    usePage: () => ({ url: '/environments/abc/commands/g1?period=24H', props: { environment: { uuid: 'abc' } } }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

it('says that the tables of work failed, also when that is known before the figures arrive', async () => {
    const props = reactive({ type: 'commands', period: { value: '24H', width: 3_600, now: 1_798_600_000 }, periods: ['24H'], query: { sort: 'time', descending: true, open: null } });
    vi.stubGlobal('document', new EventTarget());
    const { text, unmount } = mount(Group, props);

    listeners.finish.forEach((listener) => listener({ detail: { visit: { only: ['queries', 'outgoing_requests'] } } }));
    await nextTick();
    await nextTick();
    Object.assign(props, {
        group: { command: 'orders:export' },
        summary: { events: 1, previous: 0, successful: 1, failed: 0, average: 1, slowest: 1, p95: 1, p99: 1 },
        chart: { starts: [], series: {} },
        table: { rows: [], total: 0, page: 1, last_page: 1 },
    });
    await nextTick();

    expect(text()).toContain('Queries it ran: not loaded').toContain('Outgoing requests it made: not loaded').not.toContain('loading');
    unmount();
    vi.unstubAllGlobals();
});
