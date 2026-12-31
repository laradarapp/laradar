import { effectScope } from 'vue';
import { router } from '@inertiajs/vue3';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { typed, useEventQuery } from './useEventQuery.js';

const listeners = vi.hoisted(() => ({}));

const page = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    router: {
        get: vi.fn(),
        on(name, listener) {
            listeners[name] = listener;

            return () => delete listeners[name];
        },
    },
    usePage: () => page,
}));

let scope, query;

beforeEach(() => {
    page.url = '/requests?period=7D&search=old&sort=p95&direction=asc&page=3&open=a1';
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

it('opens and closes a row on the same page, and asks for nothing else', () => {
    query.open('b2');
    query.open(null);

    expect(router.get.mock.calls).toEqual([
        [
            '/requests?period=7D&search=old&sort=p95&direction=asc&page=3&open=b2',
            {},
            { only: ['opened', 'query'], preserveState: true, preserveScroll: true },
        ],
        [
            '/requests?period=7D&search=old&sort=p95&direction=asc&page=3',
            {},
            { only: ['opened', 'query'], preserveState: true, preserveScroll: true },
        ],
    ]);
});

it('says when the answer to opening a row is there', () => {
    const onSuccess = vi.fn();
    query.open('b2', { onSuccess });

    expect(router.get.mock.calls[0][2]).toMatchObject({ only: ['opened', 'query'], onSuccess });
});

it('makes a search that still waits when a row opens', () => {
    query.search('new');
    query.open('b2');
    vi.runAllTimers();

    expect(visited()).toEqual(['/requests?period=7D&search=new&sort=p95&direction=asc&open=b2']);
    expect(router.get.mock.calls[0][2].only).toEqual(['table', 'opened', 'query']);
});

it('turns the pages of one of two lists, and leaves the other', () => {
    page.url = '/users/a1?period=7D&page=3&exceptions_page=2';
    const exceptions = scope.run(() => useEventQuery({ prop: 'exceptions', page: 'exceptions_page' }));
    exceptions.goTo(3);
    exceptions.goTo(1);
    query.goTo(4);

    expect(router.get.mock.calls.map(([url, , { only }]) => [url, only])).toEqual([
        ['/users/a1?period=7D&page=3&exceptions_page=3', ['exceptions', 'query']],
        ['/users/a1?period=7D&page=3', ['exceptions', 'query']],
        ['/users/a1?period=7D&page=4&exceptions_page=2', ['table', 'query']],
    ]);
});

it('filters from the first page, with a search that still waits', () => {
    query.filter({ level: 'error' });
    query.search('new');
    query.filter({ level: null });
    vi.runAllTimers();

    expect(visited()).toEqual([
        '/requests?period=7D&search=old&sort=p95&direction=asc&level=error',
        '/requests?period=7D&search=new&sort=p95&direction=asc',
    ]);
    expect(router.get.mock.calls[0][2].only).toEqual(['table', 'query']);
});
