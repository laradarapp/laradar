// @vitest-environment mounted
import { nextTick, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import Logs from './Logs.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: { on: () => () => {}, get: vi.fn() },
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

beforeEach(() => router.get.mockClear());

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
