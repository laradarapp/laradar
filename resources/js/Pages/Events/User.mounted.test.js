// @vitest-environment mounted
import { nextTick } from 'vue';
import { router } from '@inertiajs/vue3';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import User from './User.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: { on: () => () => {}, get: vi.fn(), visit: vi.fn() },
    usePage: () => ({ url: '/environments/abc/users/a1?period=7D&page=2&exceptions_page=2', props: { environment: { uuid: 'abc' } } }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

const event = { time: '2026-12-29T14:02:11.482000Z', label: 'x', message: '', duration: null, execution: null };
const listOf = (outcome) => ({ rows: [{ ...event, outcome }], total: 150, page: 2, last_page: 3, per_page: 50 });

const show = (changes = {}) =>
    mount(User, {
        period: { value: '7D', width: 21_600, now: 1_798_600_000 },
        periods: ['7D'],
        query: { sort: 'time', descending: true },
        person: { id: '7', name: 'Zoë', username: '' },
        summary: { events: 300, requests: 150, exceptions: 150 },
        chart: { starts: [], series: {} },
        table: listOf(200),
        exceptions: listOf('handled'),
        ...changes,
    });
const buttons = (mounted, text) => mounted.all('button').filter(({ children }) => children.some((child) => child.text.includes(text)));

beforeEach(() => {
    router.get.mockClear();
    router.visit.mockClear();
});

it.each([
    ['everything', { person: null, summary: null, chart: null, table: null, exceptions: null }],
    ['only the exceptions', { exceptions: null }],
])('asks for the whole page again without %s', async (_, changes) => {
    const mounted = show(changes);
    buttons(mounted, 'Try again')[0].props.onClick();
    await nextTick();

    const [[url, { only }]] = router.visit.mock.calls;
    // On the pages that the address names.
    expect(url).toBe('/environments/abc/users/a1?period=7D&page=2&exceptions_page=2');
    expect(only).toEqual(['period', 'summary', 'chart', 'table', 'query', 'person', 'exceptions']);
    mounted.unmount();
});

it('turns the pages of each list by itself, and keeps a page that is still loading', () => {
    const mounted = show();
    buttons(mounted, 'Next').forEach(({ props }) => props.onClick());

    expect(router.get.mock.calls.map(([url, , { only }]) => [url, only])).toEqual([
        ['/environments/abc/users/a1?period=7D&page=3&exceptions_page=2', ['table', 'query']],
        ['/environments/abc/users/a1?period=7D&page=3&exceptions_page=3', ['exceptions', 'query', 'table']],
    ]);
    mounted.unmount();
});
