// @vitest-environment mounted
import { nextTick, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import Logs from './Logs.vue';

const listeners = vi.hoisted(() => ({}));
const inFlight = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { props: ['href'], render: () => null },
    router: {
        on(name, listener) {
            (listeners[name] ??= new Set()).add(listener);

            return () => listeners[name].delete(listener);
        },
        // A visit interrupts the one before it, which then ends.
        get: vi.fn((url, data, options) => {
            const interrupted = inFlight.options;
            inFlight.options = options;
            interrupted?.onFinish();
            interrupted && listeners.finish.forEach((listener) => listener({ detail: { visit: { only: [], async: false, interrupted: true } } }));
        }),
    },
    usePage: () => ({ url: '/logs?period=7D&page=3', props: { environment: { uuid: 'abc' } } }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));
// A select of the browser is more than the test renderer has.
vi.mock('@/Components/Form/AppSelect.vue', () => ({ default: { inheritAttrs: false, render: () => null } }));

const query = { search: '', sort: 'time', descending: true, open: null, level: null };

function show(table, changes = {}) {
    const props = reactive({
        period: { value: '24H', width: 3_600, now: 1_798_600_000 },
        periods: ['24H'],
        query,
        levels: ['error', 'info'],
        summary: { events: 1 },
        chart: { starts: [], series: {} },
        table: { rows: [], total: 0, page: 1, per_page: 25, ...table },
        ...changes,
    });

    return { props, mounted: mount(Logs, props) };
}

const select = (mounted) => mounted.vnodes().find(({ props }) => props?.label === 'Level').props;

const choose = (mounted, level) => select(mounted)['onUpdate:modelValue'](level);
const type = (mounted, value) => mounted.all('input')[0].props.onInput({ target: { value } });
const visited = () => router.get.mock.calls.map(([url]) => url);

/** What Inertia does when a visit ends. A failed one leaves the props as they are. */
async function finish(visit = { only: [], async: false, interrupted: false }) {
    if (!visit.async) {
        inFlight.options?.onFinish();
        delete inFlight.options;
    }
    await Promise.all([...(listeners.finish ?? [])].map((listener) => listener({ detail: { visit } })));
    await nextTick();
}

beforeEach(async () => {
    await finish();
    router.get.mockClear();
});

afterEach(() => vi.useRealTimers());

it('shows both values when two keys read the same', async () => {
    // As {"a.b": 1, "a": {"b": 2}} does.
    const context = [
        { key: 'a.b', value: '1' },
        { key: 'a.b', value: '2' },
    ];
    const { mounted } = show({
        rows: [{ time: '2026-12-29T14:02:11.482000Z', level: 'info', message: 'x', context, execution: 'e1', execution_type: 'job', execution_name: 'A' }],
        total: 1,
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

it('narrows the lines to one level, from the first page, and leaves the chart', async () => {
    const { props, mounted } = show();
    expect(select(mounted)).toMatchObject({ 'model-value': '', 'hide-label': '' });
    expect(select(mounted).options).toEqual([
        { value: '', label: 'All levels' },
        { value: 'error', label: 'Error' },
        { value: 'info', label: 'Info' },
    ]);

    select(mounted)['onUpdate:modelValue']('error');
    await nextTick();
    const [[url, , { only }]] = router.get.mock.calls;
    expect([url, only]).toEqual(['/logs?period=7D&level=error', ['table', 'query']]);
    expect(select(mounted)['model-value']).toBe('error');

    props.query = { ...query, level: 'error' };
    await finish();
    expect(select(mounted)['model-value']).toBe('error');

    // "Back".
    props.query = { ...query, level: 'info' };
    await nextTick();
    expect(select(mounted)['model-value']).toBe('info');

    select(mounted)['onUpdate:modelValue']('');
    expect(router.get.mock.lastCall[0]).toBe('/logs?period=7D');
});

it('takes a search along that is still being typed', () => {
    const { mounted } = show();
    mounted.all('input')[0].props.onInput({ target: { value: 'refused' } });
    select(mounted)['onUpdate:modelValue']('error');

    expect(router.get.mock.calls.map(([url]) => url)).toEqual(['/logs?period=7D&search=refused&level=error']);
});

it.each([
    [{ search: 'x' }, 'No line matches this search.'],
    [{ level: 'error' }, 'No line of this level in this period.'],
    [{ level: 'error', search: 'x' }, 'No line of this level matches this search.'],
])('says why there is no line with %j', (changes, text) => {
    const { mounted } = show({}, { query: { ...query, ...changes } });

    expect(mounted.text()).toContain(text);
});

it('keeps a search that is loading when a level is chosen', () => {
    vi.useFakeTimers();
    const { mounted } = show();
    type(mounted, 'foo');
    vi.advanceTimersByTime(300);
    choose(mounted, 'error');

    expect(visited()).toEqual(['/logs?period=7D&search=foo', '/logs?period=7D&search=foo&level=error']);
});

it('leads to another period with the search and the level that are loading', async () => {
    vi.useFakeTimers();
    const { mounted } = show();
    type(mounted, 'foo');
    vi.advanceTimersByTime(300);
    choose(mounted, 'error');
    await nextTick();

    const link = () => mounted.vnodes().find(({ props }) => props?.title === 'Last 24 hours').props.href;
    expect(link()).toBe('/logs?period=24H&search=foo&level=error');

    await finish();
    expect(link()).toBe('/logs?period=24H');
});

it('keeps a level that is loading when something is searched', async () => {
    vi.useFakeTimers();
    const { mounted } = show();
    choose(mounted, 'error');
    type(mounted, 'foo');
    vi.advanceTimersByTime(300);
    await nextTick();

    expect(visited()).toEqual(['/logs?period=7D&level=error', '/logs?period=7D&level=error&search=foo']);
    expect(select(mounted)['model-value']).toBe('error');
});

it('goes back to the level of the lines when they could not be loaded', async () => {
    const { mounted } = show({}, { query: { ...query, level: 'info' } });
    choose(mounted, 'error');
    await nextTick();

    // The figures of the page arrive meanwhile.
    await finish({ only: [], async: true, interrupted: false });
    expect(select(mounted)['model-value']).toBe('error');

    await finish();
    expect(select(mounted)['model-value']).toBe('info');
});

it('goes back too when it was the search that took the choice along and failed', async () => {
    vi.useFakeTimers();
    const { mounted } = show();
    choose(mounted, 'error');
    type(mounted, 'foo');
    vi.advanceTimersByTime(300);
    await nextTick();
    expect(select(mounted)['model-value']).toBe('error');

    await finish();
    expect(select(mounted)['model-value']).toBe('');
});

describe('the search box', () => {
    const shown = (mounted) => mounted.all('input')[0].props.value;
    const search = (mounted, text) => {
        type(mounted, text);
        vi.advanceTimersByTime(300);
    };

    beforeEach(() => vi.useFakeTimers());

    it('goes back to the search of the lines when they could not be loaded', async () => {
        const { mounted } = show({}, { query: { ...query, search: 'old' } });
        search(mounted, 'foo');
        await nextTick();
        expect(shown(mounted)).toBe('foo');

        await finish();
        expect(shown(mounted)).toBe('old');
    });

    it('goes back too when it was a level that took the search along and failed', async () => {
        const { mounted } = show();
        search(mounted, 'foo');
        choose(mounted, 'error');
        await nextTick();
        expect(shown(mounted)).toBe('foo');

        await finish();
        expect([shown(mounted), select(mounted)['model-value']]).toEqual(['', '']);
    });

    it('keeps what was typed while the request ran that failed, and searches for it', async () => {
        const { mounted } = show();
        search(mounted, 'foo');
        type(mounted, 'foo bar');
        await finish();
        expect(shown(mounted)).toBe('foo bar');

        vi.advanceTimersByTime(300);
        expect(visited().at(-1)).toBe('/logs?period=7D&search=foo+bar');
    });

    it('keeps its text after a search, with a space at the end', async () => {
        const { props, mounted } = show();
        search(mounted, 'foo ');
        props.query = { ...query, search: 'foo' };
        await finish();

        expect(shown(mounted)).toBe('foo ');
    });

    it.each([
        ['loads the figures', { async: true, interrupted: false }],
        ['was interrupted', { async: false, interrupted: true }],
    ])('keeps its text when a visit ends that %s', async (_, visit) => {
        const { mounted } = show();
        search(mounted, 'foo');
        await Promise.all([...listeners.finish].map((listener) => listener({ detail: { visit: { only: [], ...visit } } })));
        await nextTick();

        expect(shown(mounted)).toBe('foo');
    });
});
