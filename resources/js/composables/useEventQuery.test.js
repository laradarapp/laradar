import { effectScope } from 'vue';
import { router } from '@inertiajs/vue3';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { periodHref, typed, useEventQuery } from './useEventQuery.js';

const listeners = vi.hoisted(() => ({}));

const page = vi.hoisted(() => ({}));
const inFlight = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    router: {
        // A visit interrupts the one before it, which then ends.
        get: vi.fn((url, data, options) => {
            const interrupted = inFlight.options;
            inFlight.options = options;
            interrupted?.onFinish();
        }),
        on(name, listener) {
            listeners[name] = listener;

            return () => delete listeners[name];
        },
    },
    usePage: () => page,
}));

/** The visit ends: with a new address, or without one if it failed. */
function finish(url = page.url) {
    page.url = url;
    inFlight.options?.onFinish();
    delete inFlight.options;
}

let scope, query;

beforeEach(() => {
    page.url = '/requests?period=7D&search=old&sort=p95&direction=asc&page=3&open=a1';
    vi.useFakeTimers();
    router.get.mockClear();
    scope = effectScope();
    query = scope.run(useEventQuery);
});

afterEach(() => {
    finish();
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
        { only: ['table', 'query'], preserveState: true, preserveScroll: true, replace: false, onFinish: expect.any(Function) },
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
            { only: ['opened', 'query'], preserveState: true, preserveScroll: true, replace: false, onFinish: expect.any(Function) },
        ],
        [
            '/requests?period=7D&search=old&sort=p95&direction=asc&page=3',
            {},
            { only: ['opened', 'query'], preserveState: true, preserveScroll: true, replace: false, onFinish: expect.any(Function) },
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
    finish();
    exceptions.goTo(1);
    finish();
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

it('keeps a search that is loading when the lines are filtered or sorted, and the other way round', () => {
    const search = () => {
        query.search('new');
        vi.advanceTimersByTime(300);
    };
    search();
    query.filter({ level: 'error' });
    query.sort('total', true);
    expect(visited().slice(1)).toEqual([
        '/requests?period=7D&search=new&sort=p95&direction=asc&level=error',
        '/requests?period=7D&search=new&sort=total&direction=desc&level=error',
    ]);

    finish();
    router.get.mockClear();
    query.filter({ level: 'error' });
    search();
    expect(visited()[1]).toBe('/requests?period=7D&search=new&sort=p95&direction=asc&level=error');
    // "Back" still leads to the lines before the choice.
    expect(router.get.mock.calls.map(([, , { replace }]) => replace)).toEqual([false, false]);
});

it('asks for both lists when the second turns its page while the first loads', () => {
    page.url = '/users/a1?period=7D';
    const exceptions = scope.run(() => useEventQuery({ prop: 'exceptions', page: 'exceptions_page' }));
    query.goTo(2);
    exceptions.goTo(2);

    expect(visited()[1]).toBe('/users/a1?period=7D&page=2&exceptions_page=2');
    expect(router.get.mock.calls[1][2].only).toEqual(['exceptions', 'query', 'table']);
});

it('forgets a visit that has ended, also when it failed', () => {
    query.goTo(4);
    finish('/requests?period=7D&page=4');
    query.sort('total', true);
    // It failed, so the address is still the one before.
    finish();
    query.goTo(5);

    expect(visited().slice(1)).toEqual(['/requests?period=7D&sort=total&direction=desc', '/requests?period=7D&page=5']);
    expect(router.get.mock.calls[2][2].only).toEqual(['table', 'query']);
});

it('opens a row of a table that is loading on the page that is coming, and no longer asks for it after another change', () => {
    query.goTo(4);
    query.open('b2');
    query.sort('total', true);

    expect(router.get.mock.calls.map(([url, , { only }]) => [url, only]).slice(1)).toEqual([
        ['/requests?period=7D&search=old&sort=p95&direction=asc&page=4&open=b2', ['opened', 'query', 'table']],
        ['/requests?period=7D&search=old&sort=total&direction=desc', ['table', 'query']],
    ]);
});

it.each([
    ['search', () => query.search('new'), 'search=new&sort=p95&direction=asc'],
    ['order', () => query.sort('total', true), 'search=old&sort=total&direction=desc'],
    ['level', () => query.filter({ level: 'error' }), 'search=old&sort=p95&direction=asc&level=error'],
    ['page', () => query.goTo(4), 'search=old&sort=p95&direction=asc'],
])('leads to another period with a %s that is loading, and without a page', (_, change, expected) => {
    page.url = page.url.replace('&open=a1', '');
    change();
    vi.advanceTimersByTime(300);
    expect(router.get).toHaveBeenCalledOnce();

    expect(periodHref(page.url, '24H')).toBe(`/requests?period=24H&${expected}`);
});

it('leads to another period with the search that is being typed, not with the one that is loading', () => {
    query.search('new');
    vi.advanceTimersByTime(300);
    query.search('newer');

    expect(periodHref(page.url, '24H')).toContain('&search=newer&');
});

it('leads to another period from the address of the page once nothing is loading', () => {
    query.sort('total', true);
    finish('/requests?period=7D&sort=total&direction=desc');
    expect(periodHref(page.url, '24H')).toBe('/requests?period=24H&sort=total&direction=desc');

    query.filter({ level: 'error' });
    // It failed.
    finish();
    expect(periodHref(page.url, '24H')).toBe('/requests?period=24H&sort=total&direction=desc');
});

it('leads to another period with the row that is open on the page, whatever is loading', () => {
    query.open('b2');
    expect(new URLSearchParams(periodHref(page.url, '24H').split('?')[1]).get('open')).toBe('a1');

    query.sort('total', true);
    expect(periodHref(page.url, '24H')).toBe('/requests?period=24H&search=old&sort=total&direction=desc&open=a1');

    finish('/requests?period=7D');
    query.open('b2');
    expect(periodHref(page.url, '24H')).toBe('/requests?period=24H');
});
