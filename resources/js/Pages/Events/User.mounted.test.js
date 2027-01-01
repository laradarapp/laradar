// @vitest-environment mounted
import { nextTick } from 'vue';
import { router } from '@inertiajs/vue3';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import User from './User.vue';

const listeners = vi.hoisted(() => ({ start: new Set(), finish: new Set() }));
const page = vi.hoisted(() => ({ url: '', props: { environment: { uuid: 'abc' } } }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: {
        on(name, listener) {
            listeners[name].add(listener);

            return () => listeners[name].delete(listener);
        },
        get: vi.fn(() => send('start')),
        visit: vi.fn(),
    },
    usePage: () => page,
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

function send(name) {
    [...listeners[name]].forEach((listener) => listener({ detail: { visit: { only: [], async: false, interrupted: false } } }));
}

const event = { time: '2026-12-29T14:02:11.482000Z', label: 'x', message: '', duration: null, execution: null };
const query = { sort: 'time', descending: true, list: 'requests' };
const listOf = (outcome) => ({ rows: [{ ...event, outcome }], total: 150, page: 2, last_page: 3, per_page: 50 });

const show = (changes = {}) =>
    mount(User, {
        period: { value: '7D', width: 21_600, now: 1_798_600_000 },
        periods: ['7D'],
        query,
        person: { id: '7', name: 'Zoë', username: '' },
        summary: { events: 300, requests: 150, exceptions: 150 },
        chart: { starts: [], series: {} },
        table: listOf(200),
        ...changes,
    });
const buttons = (mounted, text) => mounted.all('button').filter(({ children }) => children.some((child) => child.text.includes(text)));

beforeEach(() => {
    page.url = '/environments/abc/users/a1?period=7D&list=exceptions&page=2';
    router.get.mockClear();
    router.visit.mockClear();
});

it.each([
    ['everything', { person: null, summary: null, chart: null, table: null }],
    ['only the list', { table: null }],
])('asks for the whole page again without %s', async (_, changes) => {
    const mounted = show(changes);
    buttons(mounted, 'Try again')[0].props.onClick();
    await nextTick();

    const [[url, { only }]] = router.visit.mock.calls;
    // On the page of the list that the address names.
    expect(url).toBe('/environments/abc/users/a1?period=7D&list=exceptions&page=2');
    expect(only).toEqual(['period', 'summary', 'chart', 'table', 'query', 'person']);
    mounted.unmount();
});

it('reads the other list from its first page, and nothing else', () => {
    page.url = '/environments/abc/users/a1?period=7D&page=2';
    const mounted = show();
    buttons(mounted, 'Exceptions')[0].props.onClick();
    send('finish');

    page.url = '/environments/abc/users/a1?period=7D&list=exceptions&page=2';
    buttons(mounted, 'Requests')[0].props.onClick();
    send('finish');

    expect(router.get.mock.calls.map(([url, , { only }]) => [url, only])).toEqual([
        ['/environments/abc/users/a1?period=7D&list=exceptions', ['table', 'query']],
        ['/environments/abc/users/a1?period=7D', ['table', 'query']],
    ]);
    mounted.unmount();
});

it('keeps the tab marked whose list is shown when the other could not be loaded', async () => {
    const mounted = show();
    const marked = () => mounted.all('button').find((button) => button.props['aria-current'] === 'true').children[0].text.trim();
    buttons(mounted, 'Exceptions')[0].props.onClick();
    send('finish');
    await nextTick();
    expect(marked()).toBe('Requests');
    mounted.unmount();
});

it('turns the pages of the list that is shown', () => {
    const mounted = show({ query: { ...query, list: 'exceptions' }, table: listOf('handled') });
    buttons(mounted, 'Next')[0].props.onClick();
    send('finish');

    expect(router.get.mock.lastCall[0]).toBe('/environments/abc/users/a1?period=7D&list=exceptions&page=3');
    mounted.unmount();
});
