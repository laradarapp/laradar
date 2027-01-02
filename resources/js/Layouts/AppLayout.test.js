import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { afterEach, expect, it, vi } from 'vitest';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppLayout from './AppLayout.vue';

const current = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Link: (props, { slots }) => h('a', props, slots.default()),
    Head: { render: () => null },
    router: { on: () => () => {} },
    usePage: () => current,
}));

afterEach(() => vi.useRealTimers());

// With the bar that every page puts into it.
const render = () =>
    renderToString(createSSRApp({ render: () => h(AppLayout, null, { default: () => h(AppPageHeader, { title: 'Requests' }) }) }));

async function links(url, component) {
    Object.assign(current, {
        url,
        component,
        props: {
            team: { id: 1, name: 'Acme' },
            environment: { uuid: 'abc', name: 'Shop', classification: 'Testing' },
            switcher: { teams: [{ id: 1, name: 'Acme' }], environments: [{ uuid: 'abc', name: 'Shop', classification: 'Testing' }] },
            user: { name: 'Zoë', email: 'zoe@acme.test' },
        },
    });
    const html = await render();

    return [...html.matchAll(/href="\/environments\/abc\/([^"]+)"/g)].map(([, link]) => link);
}

it('keeps the period, and nothing else, on the way to another event page', async () => {
    expect(await links('/environments/abc/requests?period=7D&search=orders&sort=p95&page=3', 'Events/Requests')).toEqual([
        // the tile on the rail
        'overview?period=7D',
        'overview?period=7D',
        'requests?period=7D',
        'queries?period=7D',
        'outgoing-requests?period=7D',
        'cache?period=7D',
        'jobs?period=7D',
        'commands?period=7D',
        'scheduled-tasks?period=7D',
        'mail?period=7D',
        'notifications?period=7D',
        'exceptions?period=7D',
        'logs?period=7D',
        'users?period=7D',
        'alerts',
        'settings',
    ]);
});

it('links the event pages without a period where there is none', async () => {
    expect(await links('/environments/abc/settings', 'Environments/Settings')).toContain('requests');
});

it('marks Settings on the page that deletes the environment', async () => {
    await links('/environments/abc/delete', 'Environments/Delete');
    const html = await render();

    expect(html.match(/<a[^>]*aria-current="page"[^>]*>/g)).toEqual([expect.stringContaining('/environments/abc/settings')]);
});

it('marks the page with all groups on the page of one, and keeps the period there', async () => {
    await links('/environments/abc/queries/123?period=7D&page=2', 'Events/Group');
    current.props.type = 'queries';
    const html = await render();

    expect(html.match(/<a[^>]*aria-current="page"[^>]*>/g)).toEqual([expect.stringContaining('/environments/abc/queries?period=7D"')]);
});

it('marks the page of its kind on the page of one execution, once that is known', async () => {
    await links('/environments/abc/executions/123?period=7D', 'Events/Execution');
    const marked = async (execution) => {
        current.props.execution = execution;

        return [...(await render()).matchAll(/<a[^>]*aria-current="page"[^>]*>/g)].map(([tag]) => tag.match(/href="([^"]*)"/)[1]);
    };

    expect(await marked(undefined)).toEqual([]);
    expect(await marked({ type: null })).toEqual([]);
    expect(await marked({ type: 'request' })).toEqual(['/environments/abc/requests?period=7D']);
    expect(await marked({ type: 'scheduled_task' })).toEqual(['/environments/abc/scheduled-tasks?period=7D']);
});

it('marks Members on the page that deletes the team', async () => {
    Object.assign(current, {
        url: '/teams/1/delete',
        component: 'Teams/Delete',
        props: { team: { id: 1, name: 'Acme' }, switcher: { teams: [{ id: 1, name: 'Acme' }], environments: null }, user: { name: 'Zoë', email: 'zoe@acme.test' } },
    });
    const html = await render();

    expect(html.match(/<a[^>]*aria-current="page"[^>]*>/g)).toEqual([expect.stringContaining('/teams/1/members')]);
});

it.each([
    ['is loading', undefined, null],
    ['is unknown', null, null],
    ['is recent', { last_event_at: '2026-12-29T13:00:00Z' }, ['Receiving events', 'bg-ok']],
    ['is old', { last_event_at: '2026-12-27T11:00:00Z' }, ['No events for 3 days', 'bg-warning']],
    ['was never', { last_event_at: null }, ['No events received', 'bg-ink-faint']],
])('says whether the environment receives events when the last one %s', async (_, receiving, expected) => {
    vi.useFakeTimers({ now: new Date('2026-12-30T12:00:00Z') });
    await links('/environments/abc/requests', 'Events/Requests');
    current.props.receiving = receiving;
    const html = await render();
    const [, dot, text] = html.match(/<span class="(?:[^"]* )?(bg-[\w-]+)[^"]*" aria-hidden="true"><\/span>\s*((?:Receiving|No) events[^<]*?)\s*</) ?? [];
    const [, switcherDot] = html.match(/<span class="([^"]*)" aria-hidden="true"><\/span><span class="truncate">Testing</);

    expect(expected).toEqual(text ? [text, dot] : null);
    expect(switcherDot).toContain(expected?.[1] ?? 'invisible');
    expect(html.includes('events received') || html.includes('Receiving events') || html.includes('No events')).toBe(expected !== null);
});

it('shows the rail on every page, and the environment on it only inside one', async () => {
    const tiles = (html) =>
        [...html.match(/<nav.*?<\/nav>/s)[0].matchAll(/<a([^>]*)>/g)].map(([, attributes]) => [
            attributes.match(/aria-label="([^"]*)"/)[1],
            attributes.match(/href="([^"]*)"/)[1],
            attributes.match(/aria-current="([^"]*)"/)?.[1],
        ]);

    await links('/environments/abc/jobs?period=7D', 'Events/Jobs');
    expect(tiles(await render())).toEqual([
        ['Home', '/', undefined],
        ['Shop Testing', '/environments/abc/overview?period=7D', 'true'],
        ['Team members', '/teams/1/members', undefined],
    ]);

    delete current.props.environment;
    Object.assign(current, { url: '/', component: 'Environments/Index' });
    const home = await render();
    expect(tiles(home)).toEqual([
        ['Home', '/', 'page'],
        ['Team members', '/teams/1/members', undefined],
    ]);
    expect(home).not.toContain('aria-label="Environment"');
});

const lacksTables = 'ClickHouse lacks tables that Laradar needs.';

it.each([
    [['query_events'], 'tables'],
    // It holds the figures and is a table, unlike those that fill it.
    [['event_rollups'], 'tables'],
    [['query_events_rollup', 'exception_events_user_rollup'], 'views'],
    [['query_events', 'query_events_rollup'], 'tables and views'],
])('names what is missing: %j', async (missing, kinds) => {
    await links('/environments/abc/requests', 'Events/Requests');
    current.props.pipeline = { behind: null, quarantined: 0, missing };

    expect(await render()).toContain(`ClickHouse lacks ${kinds} that Laradar needs.`);
});

it.each([
    ['while nobody has answered', undefined, false],
    ['when nobody knows', null, false],
    ['when nothing is missing', [], false],
    ['when one is missing', ['query_events'], true],
])('says that tables are missing once that is known: %s', async (_, missing, isSaid) => {
    await links('/environments/abc/requests', 'Events/Requests');

    current.props.pipeline = { behind: null, quarantined: 0, missing };
    const alone = await render();
    expect(alone.includes('role="alert"')).toBe(isSaid);
    expect(alone.includes(lacksTables)).toBe(isSaid);

    current.props.pipeline = { behind: '6 minutes', quarantined: 2, missing };
    const sentences = [...(await render()).match(/role="alert".*?<\/div>/s)[0].matchAll(/<p(?: [^>]*)?>([^<]*)/g)].map(([, text]) => text.trim());
    expect(sentences).toEqual([
        'Stored events are 6 minutes behind.',
        ...(isSaid ? [lacksTables] : []),
        '2 batches are in quarantine and need a look.',
        'Run',
    ]);
});

it('says that the disk of the spool is almost full', async () => {
    await links('/environments/abc/requests', 'Events/Requests');
    const full = 'The disk of the spool is almost full, so no more events are stored.';

    for (const [isFull, behind, quarantined, isSaid] of [
        [true, null, 0, true],
        [true, '6 minutes', 2, true],
        [false, '6 minutes', 2, false],
    ]) {
        current.props.pipeline = { behind, quarantined, isFull, missing: [] };
        expect((await render()).includes(full)).toBe(isSaid);
    }
});

it.each([
    [null, '25 minutes ago', 'Alerts were last checked 25 minutes ago. Is laradar:notify running?'],
    [null, 'never', 'Alerts have never been checked. Is laradar:notify running?'],
    [{ behind: '6 minutes', quarantined: 0, isFull: false, missing: [] }, 'never', 'behind. Alerts have never been checked.'],
])('says that alerts are not checked, with the pipeline %j: %s', async (pipeline, unchecked, sentence) => {
    await links('/environments/abc/requests', 'Events/Requests');
    Object.assign(current.props, { pipeline, unchecked });
    const banner = (await render()).match(/role="alert".*?<\/div>/s)[0];

    expect(banner.replace(/<!--.*?-->/g, '').replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ')).toContain(sentence);
    expect(banner.match(/font-medium text-ink/g)).toHaveLength(1);
    current.props.unchecked = null;
});

it('shows no banner for a batch on its way', async () => {
    await links('/environments/abc/requests', 'Events/Requests');

    for (const pipeline of [null, { behind: null, quarantined: 0 }]) {
        current.props.pipeline = pipeline;
        expect(await render()).not.toContain('role="alert"');
    }
});
