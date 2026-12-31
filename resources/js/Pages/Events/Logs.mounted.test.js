// @vitest-environment mounted
import { nextTick } from 'vue';
import { expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import Logs from './Logs.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: { on: () => () => {} },
    usePage: () => ({ url: '/logs', props: { environment: { uuid: 'abc' } } }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

it('shows both values when two keys read the same', async () => {
    // As {"a.b": 1, "a": {"b": 2}} does.
    const context = [
        { key: 'a.b', value: '1' },
        { key: 'a.b', value: '2' },
    ];
    const mounted = mount(Logs, {
        period: { value: '24H', width: 3_600, now: 1_798_600_000 },
        periods: ['24H'],
        query: { search: '', sort: 'time', descending: true },
        summary: { events: 1 },
        chart: { starts: [], series: {} },
        table: {
            rows: [{ time: '2026-12-29T14:02:11.482000Z', level: 'info', message: 'x', context, execution: 'e1', execution_type: 'job', execution_name: 'A' }],
            total: 1,
            page: 1,
            per_page: 25,
        },
    });

    mounted
        .all('button')
        .find(({ props }) => props['aria-expanded'] === false)
        .props.onClick();
    await nextTick();

    expect(mounted.text()).toContain('a.b1a.b2');

    // Vue loses track of elements that share a key.
    const keys = mounted
        .vnodes()
        .filter(({ type, key, children }) => type === 'div' && key !== null && children[0]?.type === 'dt')
        .map(({ key }) => key);
    expect(keys).toEqual([0, 1]);
});
