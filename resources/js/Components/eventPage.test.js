import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { afterEach, expect, it, vi } from 'vitest';
import AppEventPage from './AppEventPage.vue';
import AppPeriodSelector from './AppPeriodSelector.vue';
import AppTable from './AppTable.vue';
import { typed } from '../composables/useEventQuery.js';

const url = '/environments/1/requests?period=7D&search=orders&sort=p95&page=3';
const shared = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { on: () => () => {} },
    usePage: () => ({
        url: shared.url ?? url,
        props: { environment: { uuid: 'abc' }, receiving: shared.receiving },
    }),
}));

afterEach(() => {
    vi.useRealTimers();
    vi.unstubAllEnvs();
    delete shared.receiving;
    delete shared.url;
});

const render = (component, props, slots = {}) => renderToString(createSSRApp({ render: () => h(component, props, slots) }));

const page = {
    title: 'Requests',
    noun: 'requests',
    source: 'Request',
    period: { value: '7D', width: 21_600, now: 1_798_600_000 },
    periods: ['1H', '24H', '7D', '14D'],
};
const figures = { summary: { events: 1 }, chart: {}, table: {} };

it('links every offered period, keeps the search and order, and drops the page', async () => {
    const html = await render(AppPeriodSelector, { periods: ['1H', '7D'], current: '7D' });

    expect(html.match(/href="[^"]+"/g)).toEqual([
        'href="/environments/1/requests?period=1H&amp;search=orders&amp;sort=p95"',
        'href="/environments/1/requests?period=7D&amp;search=orders&amp;sort=p95"',
    ]);
    expect(html.match(/aria-current="true"/g)).toHaveLength(1);
});

it('keeps the list of a user that is shown, and drops its page', async () => {
    shared.url = '/environments/1/users/a1?period=7D&list=exceptions&page=3';
    const selector = await render(AppPeriodSelector, { periods: ['14D'], current: '7D' });
    const empty = await render(AppEventPage, { ...page, ...figures, summary: { events: 0 } });

    for (const html of [selector, empty]) {
        expect(html).toContain('href="/environments/1/users/a1?period=14D&amp;list=exceptions"');
    }
});

it('takes a search that is still being typed along to another period', async () => {
    typed.value = { search: 'new' };
    const html = await render(AppPeriodSelector, { periods: ['1H'], current: '7D' });
    typed.value = {};

    expect(html).toContain('href="/environments/1/requests?period=1H&amp;search=new&amp;sort=p95"');
});

it.each([
    ['nothing has arrived', {}, 'flex-1" role="status"'],
    ['a figure is unavailable', { ...figures, table: null }, 'Request data is unavailable'],
    ['there are no events', { ...figures, summary: { events: 0 } }, 'No requests in the last 7 days'],
    ['there are events', figures, 'the figures'],
])('shows one state when %s', async (_, props, expected) => {
    const html = await render(AppEventPage, { ...page, ...props }, { default: () => 'the figures' });
    const states = ['flex-1" role="status"', 'Request data is unavailable', 'No requests in the last 7 days', 'the figures'];

    expect(states.filter((state) => html.includes(state))).toEqual([expected]);
});

it('offers the next longer period when there are no events, unless it is the longest', async () => {
    const empty = { ...page, ...figures, summary: { events: 0 } };

    expect(await render(AppEventPage, empty)).toContain('Show the last 14 days');
    expect(await render(AppEventPage, { ...empty, period: { ...page.period, value: '14D' } })).not.toContain('Show the last');
});

it.each([
    [{ last_event_at: '2026-12-27T09:14:00Z' }, 'Laradar last received events from this environment 3 days ago, on 27 December at 09:14.'],
    [{ last_event_at: '2026-12-30T11:59:59Z' }, 'Laradar last received events from this environment just now, on 30 December at 11:59.'],
    [{ last_event_at: null }, null],
    [null, null],
    [undefined, null],
])('says beside an empty period when events last arrived: %j', async (receiving, sentence) => {
    vi.stubEnv('TZ', 'UTC');
    vi.useFakeTimers({ now: new Date('2026-12-30T12:00:00Z') });
    shared.receiving = receiving;
    const html = await render(AppEventPage, { ...page, ...figures, summary: { events: 0 } });

    expect(html.match(/Laradar last received[^.]*\./)?.[0] ?? null).toBe(sentence);
    expect(html).toMatch(/href="\/environments\/abc\/settings#connect"[^>]*>(<!--.*?-->|\s)*Setup steps/);
});

it('shows the order, the count and the pages of an event table', async () => {
    const html = await render(AppTable, {
        columns: [
            { key: 'route', label: 'Route', sortable: true },
            { key: 'total', label: 'Total', align: 'right', sortable: true },
            { key: 'state', label: 'State' },
        ],
        rows: [{ id: 'a', route: '/orders', total: 2, state: 'x' }],
        rowKey: 'id',
        empty: 'None.',
        query: { search: 'orders', sort: 'total', descending: true },
        paging: { total: 1_026, page: 42, per_page: 25 },
        noun: ['route', 'routes'],
        searchLabel: 'Search routes',
    });

    expect(html.match(/aria-sort="\w+"/g)).toEqual(['aria-sort="descending"']);
    expect(html).toContain('1,026 routes').toContain('1,026 to 1,026 of 1,026 routes').toContain('value="orders"');
    // The first page is far away, and there is no next one.
    expect(html.match(/<button[^>]* aria-disabled="true"/g)).toHaveLength(1);
});

it('holds room for the chevron in every heading that can be sorted', async () => {
    const headings = async (sort, descending) => {
        const html = await render(AppTable, {
            columns: [
                { key: 'route', label: 'Route', takesRest: true, sortable: true },
                { key: 'total', label: 'Total', align: 'right', sortable: true },
                { key: 'p95', label: 'p95', align: 'right', sortable: true },
                { key: 'state', label: 'State' },
            ],
            rows: [],
            rowKey: 'id',
            empty: 'None.',
            query: { sort, descending },
        });

        return [...html.matchAll(/<th[^>]*>.*?<\/th>/gs)].map(([heading]) => ({
            chevrons: heading.match(/<svg[^>]*>/g)?.map((tag) => !tag.includes('invisible')) ?? [],
            isBeside: /<svg[^>]*absolute right-full/.test(heading),
            cuts: /<th[^>]*truncate/.test(heading),
            button: heading.match(/<button[^>]*class="([^"]*)"/)?.[1].split(' ') ?? [],
        }));
    };

    const byTotal = await headings('total', true);
    const byP95 = await headings('p95', false);

    expect(byTotal.map(({ chevrons }) => chevrons)).toEqual([[false], [true], [false], []]);
    expect(byP95.map(({ chevrons }) => chevrons)).toEqual([[false], [false], [true], []]);
    // Sorted or not, a heading differs in its colour only: bold is wider.
    expect(byTotal[1].button.filter((name) => !byP95[1].button.includes(name))).toEqual(['text-ink']);
    expect(byP95[1].button.filter((name) => !byTotal[1].button.includes(name))).toEqual([]);
    // That of a number takes no width, and would not be seen in a heading that cuts what is outside of it.
    expect(byTotal.map(({ isBeside }) => isBeside)).toEqual([false, true, true, false]);
    expect(byTotal.filter(({ isBeside }) => isBeside).some(({ cuts }) => cuts)).toBe(false);
});

it('is a grid that keeps the roles of a table when a column takes the rest, with the whole of what may be cut', async () => {
    const props = { rows: [{ id: 'a', job: 'Sync', queue: 'exports', total: 2 }], rowKey: 'id', empty: 'None.', isOpen: () => true };
    const columns = (job) => [{ key: 'job', label: 'Job', ...job }, { key: 'queue', label: 'Queue', canBeLong: true }, { key: 'total', label: 'Total' }];
    const grid = await render(AppTable, { ...props, columns: columns({ takesRest: true }) }, { detail: () => 'more' });
    const plain = await render(AppTable, { ...props, columns: columns() }, { detail: () => 'more' });

    expect(grid).toContain('grid-template-columns:minmax(28%, auto) minmax(84px, max-content) max-content');
    expect(grid.match(/role="(table|rowgroup|row|columnheader|cell)"/g)).toHaveLength(1 + 2 + 3 + 3 + 4);
    expect(grid).toContain('title="exports"').not.toContain('title="Sync"');
    // What opens must not make the columns wider, and a row may grow with its text.
    expect(grid).toContain('contain-inline-size').toContain('min-h-11');
    expect(plain.replace(/<!--.*?-->/gs, '')).not.toMatch(/grid|contain-inline-size|min-h-11|title=/);
});

it('stays a plain table without a query', async () => {
    const html = await render(AppTable, { columns: [{ key: 'name', label: 'Name' }], rows: [], rowKey: 'name', empty: 'None yet.' });

    expect(html).toContain('None yet.');
    expect(html).not.toMatch(/<(input|button)/);
});

it('has no search without a label for it, but an order and pages', async () => {
    const html = await render(AppTable, {
        columns: [{ key: 'time', label: 'Time', sortable: true }],
        rows: [{ id: 0, time: 'x' }],
        rowKey: 'id',
        empty: 'None.',
        query: { sort: 'time', descending: true },
        paging: { total: 1, page: 1, last_page: 1, per_page: 50 },
        noun: ['request', 'requests'],
    });

    expect(html).toContain('aria-sort="descending"').toContain('1 to 1 of 1 request').not.toContain('<input');
});

it('leads back, and says more than the period, only where it is told to', async () => {
    const plain = await render(AppEventPage, page);
    const link = 'aria-label="All requests"';
    expect(plain).toMatch(/Last 7 days, to \d\d:\d\d today<\/p>/).not.toContain(link);

    const ofGroup = await render(AppEventPage, { ...page, back: { href: '/back', label: 'All requests' }, addition: 'pgsql' });
    expect(ofGroup).toMatch(/Last 7 days, to \d\d:\d\d today · pgsql<\/p>/);
    expect(ofGroup.match(/<a[^>]*href="\/back"[^>]*>/)[0]).toContain(link);
});
