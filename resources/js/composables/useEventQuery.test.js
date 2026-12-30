import { effectScope } from 'vue';
import { router } from '@inertiajs/vue3';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { typed, useEventQuery } from './useEventQuery.js';

const listeners = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    router: {
        get: vi.fn(),
        on(name, listener) {
            listeners[name] = listener;

            return () => delete listeners[name];
        },
    },
    usePage: () => ({ url: '/requests?period=7D&search=old&sort=p95&direction=asc&page=3' }),
}));

let scope, query;

beforeEach(() => {
    vi.useFakeTimers();
    router.get.mockClear();
    scope = effectScope();
    query = scope.run(useEventQuery);
});

afterEach(() => {
    scope.stop();
    vi.useRealTimers();
});

const visited = () => router.get.mock.calls.map(([url]) => url);

it('keeps everything else when the page changes', () => {
    query.goTo(4);
    query.goTo(1);

    expect(visited()).toEqual([
        '/requests?period=7D&search=old&sort=p95&direction=asc&page=4',
        '/requests?period=7D&search=old&sort=p95&direction=asc',
    ]);
});

it('starts at the first page when the order changes, and loads only the table', () => {
    query.sort('total', true);

    expect(router.get).toHaveBeenCalledExactlyOnceWith(
        '/requests?period=7D&search=old&sort=total&direction=desc',
        {},
        { only: ['table', 'query'], preserveState: true, preserveScroll: true },
    );
});

it('searches once, 300 ms after the last key', () => {
    query.search('n');
    vi.advanceTimersByTime(299);
    query.search('new');
    vi.advanceTimersByTime(299);
    expect(visited()).toEqual([]);

    vi.advanceTimersByTime(1);
    expect(visited()).toEqual(['/requests?period=7D&search=new&sort=p95&direction=asc']);
    expect(router.get.mock.calls[0][2].replace).toBe(true);
});

it('takes a typed text along when the order changes before the search', () => {
    query.search('new');
    query.sort('total', true);
    vi.runAllTimers();

    expect(visited()).toEqual(['/requests?period=7D&search=new&sort=total&direction=desc']);
});

it('does not search after the page was left', () => {
    query.search('new');
    scope.stop();
    vi.runAllTimers();

    expect(visited()).toEqual([]);
});

it('leaves a typed text to a visit that starts before the search, and does not search during it', () => {
    query.search('new');
    expect(typed.value).toEqual({ search: 'new' });

    // The figures of the page arrive.
    listeners.start({ detail: { visit: { async: true } } });
    expect(typed.value).toEqual({ search: 'new' });

    listeners.start({ detail: { visit: { async: false } } });
    vi.runAllTimers();

    expect(visited()).toEqual([]);
    expect(typed.value).toEqual({});
});

it('forgets a typed text with the page', () => {
    query.search('new');
    scope.stop();

    expect(typed.value).toEqual({});
    expect(listeners).toEqual({});
});
