import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { afterEach, expect, it, vi } from 'vitest';
import AppLayout from './AppLayout.vue';

const current = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { on: () => () => {} },
    usePage: () => current,
}));

afterEach(() => vi.useRealTimers());

async function links(url, component) {
    Object.assign(current, {
        url,
        component,
        props: {
            team: { id: 1, name: 'Acme' },
            environment: { uuid: 'abc', name: 'Shop', classification: 'Testing' },
            switcher: { teams: [{ id: 1, name: 'Acme' }], environments: [{ uuid: 'abc', name: 'Shop', classification: 'Testing' }] },
            user: { name: 'Zoë' },
        },
    });
    const html = await renderToString(createSSRApp({ render: () => h(AppLayout) }));

    return [...html.matchAll(/href="\/environments\/abc\/([^"]+)"/g)].map(([, link]) => link);
}

it('keeps the period, and nothing else, on the way to another event page', async () => {
    expect(await links('/environments/abc/requests?period=7D&search=orders&sort=p95&page=3', 'Events/Requests')).toEqual([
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
        'settings',
    ]);
});

it('links the event pages without a period where there is none', async () => {
    expect(await links('/environments/abc/settings', 'Environments/Settings')).toContain('requests');
});

it('marks Settings on the page that deletes the environment', async () => {
    await links('/environments/abc/delete', 'Environments/Delete');
    const html = await renderToString(createSSRApp({ render: () => h(AppLayout) }));

    expect(html.match(/<a[^>]*aria-current="page"[^>]*>/g)).toEqual([expect.stringContaining('/environments/abc/settings')]);
});

it('marks Members on the page that deletes the team', async () => {
    Object.assign(current, {
        url: '/teams/1/delete',
        component: 'Teams/Delete',
        props: { team: { id: 1, name: 'Acme' }, switcher: { teams: [{ id: 1, name: 'Acme' }], environments: null }, user: { name: 'Zoë' } },
    });
    const html = await renderToString(createSSRApp({ render: () => h(AppLayout) }));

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
    const html = await renderToString(createSSRApp({ render: () => h(AppLayout) }));
    const [, text, dot] = html.match(/>\s*((?:Receiving|No) events[^<]*?)\s*<span class="(?:[^"]* )?(bg-[\w-]+)/) ?? [];

    expect(expected).toEqual(text ? [text, dot] : null);
    expect(html.includes('events received') || html.includes('Receiving events') || html.includes('No events')).toBe(expected !== null);
});
