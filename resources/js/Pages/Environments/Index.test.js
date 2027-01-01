import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import Index from './Index.vue';

const current = vi.hoisted(() => ({}));
const listeners = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { on: (name, listener) => ((listeners[name] = listener), () => {}) },
    usePage: () => current,
}));
const drawn = vi.hoisted(() => []);
vi.mock('vue-echarts', () => ({ default: (_, { attrs }) => (drawn.push(attrs.option), null) }));

const environments = [
    { uuid: 'abc', name: 'API', classification: 'Testing', team: 'Billing' },
    { uuid: 'def', name: 'Shop', classification: 'Production', team: 'Acme' },
    { uuid: 'ghi', name: 'Site', classification: 'Production', team: 'Acme' },
];
const nothing = { this_month: 0, last_month: 0, last_month_so_far: 0, last_event_at: null, days: Array(30).fill(0) };
const figures = {
    abc: { ...nothing, this_month: 5, last_month: 9, last_month_so_far: 4, last_event_at: '2026-12-26T12:00:00Z', days: [2, 3, 0] },
    def: { ...nothing, this_month: 1_500_000, last_month: 7, last_event_at: '2026-12-30T11:58:00Z' },
    ghi: nothing,
};

beforeEach(() => vi.useFakeTimers({ now: new Date('2026-12-30T12:00:00Z') }));
afterEach(() => vi.useRealTimers());

function html(props = {}, teams = [{ id: 1, name: 'Acme' }]) {
    Object.assign(current, { url: '/', props: { switcher: { teams } } });
    const page = { team: { id: 1, name: 'Acme' }, environments, retention_days: 30, ...props };

    return renderToString(createSSRApp({ render: () => h(Index, page) }));
}

/** The texts on the page, in their order. */
async function texts(props) {
    const lines = (await html(props)).replace(/<!--.*?-->/g, '').replace(/<[^>]*>/g, '\n').split('\n');

    return lines.map((line) => line.trim()).filter((line) => line !== '');
}

it('opens an environment at its overview, and creates one in the current team', async () => {
    const page = await html();

    expect(page).toContain('href="/environments/abc/overview"');
    expect(page).toContain('href="/teams/1/environments/create"');
});

it('names the team of each environment once there are several', async () => {
    expect(await html()).not.toContain('Billing');
    expect(await html({}, [{ id: 1 }, { id: 2 }])).toContain('Billing');
});

it('shows the names in their order, and no numbers of events, until the figures are there', async () => {
    const page = await texts();

    expect(page.filter((text) => ['API', 'Shop', 'Site'].includes(text))).toEqual(['API', 'Shop', 'Site']);
    expect((await html()).match(/role="status"/g)).toHaveLength(2);
    expect(page.filter((text) => /^\d/.test(text))).toEqual(['1 to 30 December', '3', '30 days']);
    expect(page.join()).not.toMatch(/receiving events|quiet|No events|NaN/);
});

it('shows the figures, with the most active environment first', async () => {
    const page = await texts({ figures });

    expect(page.slice(page.indexOf('Events this month'), page.indexOf('Environment'))).toEqual([
        ...['Events this month', '1.50M', '1 to 30 December'],
        ...['Events last month', '16', 'All of November'],
        ...['Environments', '3', '1 receiving events, 2 quiet'],
        ...['Events are kept for', '30 days', 'Set in the server&#39;s configuration'],
    ]);
    expect(page.slice(page.indexOf('Last 30 days') + 1)).toEqual([
        ...['Shop', 'Production', '2 min ago', '1.50M', '7', '–'],
        ...['API', 'Testing', 'No events for 4 days', '5', '9', '+25.0%'],
        ...['Site', 'Production', 'No events received', '0', '0', '–'],
    ]);
});

it('says what each sparkline shows', async () => {
    expect((await html({ figures })).match(/aria-label="[^"]*"/g)).toContain(
        'aria-label="5 events in the last 30 days, at most 3 in one day"',
    );
});

it('leaves out an environment that is gone since the page was opened', async () => {
    const page = await texts({ figures: { abc: figures.abc } });

    expect(page).toContain('API').not.toContain('Shop').not.toContain('Site');
    expect(page).toContain('0 receiving events, 1 quiet');
});

it('keeps the names, and shows no number at all, when the figures are unavailable', async () => {
    const page = await texts({ figures: null });

    expect(page).toContain('Event data is unavailable').toContain('API').toContain('Shop').toContain('Site');
    expect(page.slice(0, page.indexOf('Try again')).join()).not.toMatch(/\d/);
    expect(page.slice(page.indexOf('Environment'))).toEqual([
        ...['Environment', 'API', 'Testing', 'Shop', 'Production', 'Site', 'Production'],
    ]);
});

it('has a strip for a user without environments', async () => {
    const page = await texts({ environments: [], figures: [] });

    expect(page).toContain('No environments yet.').not.toContain('0 receiving events');
});

it('names the day of each point, in UTC', async () => {
    drawn.length = 0;
    await html({ figures: { def: figures.def } });
    const [{ tooltip }] = drawn;
    const day = (dataIndex) => tooltip.formatter([{ dataIndex }]).match(/font-semibold">([^<]*)</)[1];

    expect([day(0), day(28), day(29)]).toEqual(['1 Dec (UTC)', '29 Dec (UTC)', 'Today so far']);
});
