import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import User from './User.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { on: () => () => {} },
    usePage: () => ({
        url: '/environments/abc/users/a1?period=7D&page=2',
        props: { environment: { uuid: 'abc' }, user: { name: 'Signed In', email: 'signed.in@acme.test' } },
    }),
}));
vi.mock('@/Components/AppEventChart.vue', () => ({ default: { render: () => null } }));

const time = '2026-12-29T14:02:11.482000Z';
const request = { time, label: 'POST /checkout', message: '', outcome: 500, duration: 1_310_000, execution: { id: 'e1' } };
const exception = { time, label: 'App\\OutOfStock', message: 'No "stock"', outcome: 'unhandled', duration: null, execution: { id: 'e2' } };
const listOf = (rows, total = rows.length) => ({ rows, total, page: 1, last_page: Math.max(1, Math.ceil(total / 50)), per_page: 50 });

const inExceptions = { query: { sort: 'time', descending: true, list: 'exceptions' }, table: listOf([exception], 3) };

async function render(changes = {}) {
    const html = await renderToString(
        createSSRApp({
            render: () =>
                h(User, {
                    period: { value: '7D', width: 21_600, now: 1_798_600_000 },
                    periods: ['1H', '24H', '7D'],
                    query: { sort: 'time', descending: true, list: 'requests' },
                    person: { id: '1207', name: 'Zoë Müller', username: 'zoe@acme.test' },
                    summary: { events: 63, requests: 60, exceptions: 3 },
                    chart: { starts: [], series: {} },
                    table: listOf([request], 60),
                    ...changes,
                }),
        }),
    );

    return html.replace(/<!--.*?-->/g, '').replaceAll('&quot;', '"');
}

const title = (html) => html.match(/<h1[^>]*>([^<]*)</)[1];
const textOf = (html) => html.replace(/<[^>]*>/g, '\n').replace(/\s*\n\s*/g, '\n');
/** The text of the list, by line, from its tabs on. */
const listText = (html) => textOf(html.split('aria-label="Lists">')[1]);
const headings = (html) => [...html.split('<thead')[1].matchAll(/<th [^>]*>([^<]*)/g)].map(([, label]) => label);
const markedTab = (html) => textOf(html.match(/<button[^>]*aria-current="true"[^>]*>.*?<\/button>/s)[0]).trim();
const executionLinks = (html) =>
    [...html.matchAll(/<a href="([^"]*\/executions\/[^"]*)"[^>]*title="([^"]*)"[^>]*>([^<]*)</g)].map(([, ...parts]) => parts);

it('shows who it is, the figures and the requests', async () => {
    const html = await render();

    expect(title(html)).toBe('Zoë Müller');
    expect(html).toMatch(/Last 7 days, to \d\d:\d\d today · zoe@acme\.test<\/p>/);
    expect(html).toContain('href="/environments/abc/users?period=7D"').toContain('aria-label="All users"');
    expect(textOf(html)).toContain('\nRequests per 6 hours\n').toContain('\nRequests\n60\nExceptions\n3\n');
    expect(html.match(/<table/g)).toHaveLength(1);
    expect(headings(html)).toEqual(['Time', 'Status', 'Request', 'Duration']);
    expect(listText(html)).toMatch(/^\nRequests\n60\nExceptions\n3\n60 requests\n/).toMatch(/\n500\nPOST \/checkout\n1\.3 s\n/);
    expect(markedTab(html)).toBe('Requests\n60');
    expect(html).not.toContain('type="search"').not.toContain('aria-sort');
});

it('shows the exceptions in the other tab', async () => {
    const html = await render(inExceptions);

    expect(html.match(/<table/g)).toHaveLength(1);
    expect(headings(html)).toEqual(['Time', 'Exception', 'Message', 'State']);
    expect(listText(html))
        .toMatch(/^\nRequests\n60\nExceptions\n3\n3 exceptions\n/)
        .toMatch(/\nApp\\OutOfStock\nNo "stock"\nUnhandled\n/);
    expect(markedTab(html)).toBe('Exceptions\n3');
    expect(html).toContain('title="No "stock""');
});

it('has no username beside the period of a user without one', async () => {
    expect(await render({ person: { id: '1207', name: '1207', username: '' } })).toMatch(/Last 7 days, to \d\d:\d\d today<\/p>/);
});

it('leads from each event to its execution in the same period, unless the id leads nowhere', async () => {
    const moment = expect.stringMatching(/^\d+ \w+ \d\d:02:11\.482$/);

    expect(executionLinks(await render())).toEqual([
        ['/environments/abc/executions/e1?period=7D', 'What happened during this request', moment],
    ]);
    expect(executionLinks(await render(inExceptions))).toEqual([
        ['/environments/abc/executions/e2?period=7D', 'What happened around this exception', moment],
    ]);
    expect(executionLinks(await render({ table: listOf([{ ...request, execution: null }]) }))).toEqual([]);
});

it('says that a list is empty, beside the count of the other', async () => {
    const withoutRequests = await render({ summary: { events: 3, requests: 0, exceptions: 3 }, table: listOf([]) });
    expect(listText(withoutRequests)).toContain('\nRequests\n0\nExceptions\n3\n').toContain('No requests in this period.');

    const withoutExceptions = await render({ ...inExceptions, summary: { events: 60, requests: 60, exceptions: 0 }, table: listOf([]) });
    expect(listText(withoutExceptions)).toContain('\nRequests\n60\nExceptions\n0\n').toContain('No exceptions in this period.');
});

const nothing = { summary: { events: 0, requests: 0, exceptions: 0 }, table: listOf([]) };

it('tells a user of whom nothing is stored from one without events in the period', async () => {
    const unknown = await render({ ...nothing, person: null });
    expect(title(unknown)).toBe('User');
    expect(unknown).toContain('Nothing is stored for this user').not.toContain('in the last 7 days');

    const quiet = await render(nothing);
    expect(title(quiet)).toBe('Zoë Müller');
    expect(quiet).toContain('No requests or exceptions of this user in the last 7 days').not.toContain('Nothing is stored');
});

it('loads, and never calls the signed-in person by mistake', async () => {
    const html = await render({ person: undefined, summary: undefined, chart: undefined, table: undefined });

    expect(title(html)).toBe('User');
    expect(html).toContain('role="status"').not.toContain('Signed In');
});

it.each([
    ['everything', { person: null, summary: null, chart: null, table: null }],
    ['only the list', { table: null }],
])('is unavailable as a whole without %s', async (_, changes) => {
    const html = await render(changes);

    expect(html).toContain('User data is unavailable').not.toContain('Nothing is stored').not.toContain('aria-label="Lists"');
});
