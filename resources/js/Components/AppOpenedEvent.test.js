// @vitest-environment mounted
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import { mount } from '../testing/mount.js';
import AppOpenedEvent from './AppOpenedEvent.vue';

vi.mock('@inertiajs/vue3', () => ({
    Link: (props, { slots }) => h('a', props, slots.default()),
    usePage: () => ({ props: { environment: { uuid: 'abc' } } }),
}));

const query = { kind: 'query', group: 'q1', offset: 340, label: 'select the beginning', is_label_cut: true };
const request = { kind: 'outgoing_request', group: 'h1', offset: 340, label: 'api.example.com', is_label_cut: false };
const run = { duration: 3_100, execution_type: 'job', execution_name: 'App\\Jobs\\Charge' };
const sql = `select *\n  from "carts" where "note" <> ? and ${'x'.repeat(600)}`;
const openedQuery = (changes) => ({
    id: 'query.1.0',
    event: { ...run, sql, connection: 'pgsql' },
    summary: { events: 1_200, previous: null, total_time: 2_400_000, average: 2_000, slowest: 9_000, p95: 4_000, p99: 8_000, groups: 1 },
    ...changes,
});
const openedRequest = (status) => ({
    id: 'outgoing.1.0',
    event: { ...run, host: 'api.example.com', status },
    summary: { events: 10, previous: null, success: 7, client_errors: 2, server_errors: 1, average: 2_000, slowest: 9_000, p95: 4_000, p99: 8_000 },
});

const render = async (props) =>
    (await renderToString(createSSRApp({ render: () => h(AppOpenedEvent, { row: query, period: '24H', ...props }) }))).replace(/<!--.*?-->/g, '');
const textOf = (html) => html.replace(/<[^>]*>/g, '\n').replace(/\s*\n\s*/g, '\n');

it('shows the whole statement, this run, and the figures of the query with a link to its page', async () => {
    const html = await render({ opened: openedQuery() });

    expect(html).toContain(`${sql.replaceAll('"', '&quot;').replace('<>', '&lt;&gt;')}</pre>`);
    expect(textOf(html)).toContain('\nDuration\n3.1 ms\nAfter\n340 µs\nConnection\npgsql\nRan by\nJob Charge\nThis query over the last 24 hours\nAll runs of this query\n');
    expect(textOf(html)).toContain('\nQueries\n1,200\n').toContain('\nTotal time\n2.4 s\n').toContain('\nAverage duration\n2 ms\n').toContain('\np95 duration\n4 ms\n');
    expect(html).toContain('title="Job App\\Jobs\\Charge"').toContain('href="/environments/abc/queries/q1?period=24H"');
});

it.each([
    [200, '200'],
    [0, 'Failed'],
])('shows an outgoing request with the status %i, and the figures of its host', async (status, shown) => {
    const html = await render({ row: request, period: '7D', opened: openedRequest(status) });

    expect(textOf(html)).toContain(
        `\nHost\napi.example.com\nStatus\n${shown}\nDuration\n3.1 ms\nAfter\n340 µs\nRan by\nJob Charge\nThis host over the last 7 days\nAll requests to this host\n`,
    );
    expect(textOf(html)).toContain('\n5xx responses\n1\n').not.toContain('Connection');
    expect(html).toContain('href="/environments/abc/outgoing-requests/h1?period=7D"').not.toContain('<pre');
});

it('shows the run without its figures, and no zeros, when these are unavailable', async () => {
    const text = textOf(await render({ opened: openedQuery({ summary: null }) }));

    expect(text).toContain('\n3.1 ms\n').toContain('These figures are unavailable').not.toContain('Total time').not.toContain('\n0');
});

it('asks again when only the figures are unavailable', () => {
    const onRetry = vi.fn();
    const mounted = mount(AppOpenedEvent, { row: query, period: '24H', opened: openedQuery({ summary: null }), onRetry });
    const buttons = mounted.all('button');
    expect(buttons).toHaveLength(1);
    expect(mounted.text()).toContain('Try again');

    buttons[0].props.onClick();
    expect(onRetry).toHaveBeenCalledOnce();
    mounted.unmount();
});

it('shows what the line has of the statement or host until the whole is there, and only then', async () => {
    const loading = await render({});
    expect(loading).toMatch(/<pre[^>]*role="region" aria-label="Statement"[^>]*>select the beginning…<\/pre>.*role="status"/s);
    expect(await render({ row: { ...query, is_label_cut: false } })).toContain('>select the beginning</pre>');
    expect(textOf(await render({ row: request }))).toContain('\nHost\napi.example.com\n').toContain('\nLoading\n');

    expect(await render({ opened: openedQuery() })).not.toContain('the beginning');
    expect(await render({ hasFailed: true })).not.toContain('the beginning');
    expect(await render({ opened: null })).not.toContain('the beginning');
});

it('says that there was none in the period, instead of an average of nothing', async () => {
    const text = textOf(await render({ opened: openedQuery({ summary: { ...openedQuery().summary, events: 0, average: 0 } }) }));

    expect(text).toContain('No runs of this query in the last 24 hours.').not.toContain('Average duration');
});

it('says what an older beacon does not record', async () => {
    const event = { ...openedQuery().event, execution_type: null, execution_name: '' };

    expect(textOf(await render({ opened: openedQuery({ event }) }))).toContain('\nRan by\nNot recorded\n');
});

it.each([
    [{ opened: { id: 'query.1.0', event: null, summary: null } }, 'This query is not stored any more.'],
    [{ row: request, opened: { id: 'outgoing.1.0', event: null, summary: null } }, 'This outgoing request is not stored any more.'],
    [{ opened: null }, 'cannot reach its event storage, so there is no query'],
    [{ hasFailed: true }, 'The request for this query failed.'],
    [{}, 'role="status"'],
])('has one state for %j', async (props, expected) => {
    const html = await render(props);
    const states = [
        'This query is not stored any more.',
        'This outgoing request is not stored any more.',
        'cannot reach its event storage, so there is no query',
        'The request for this query failed.',
        'role="status"',
        'Ran by',
    ];

    expect(states.filter((state) => html.includes(state))).toEqual([expected]);
});
