// @vitest-environment mounted
import { h, nextTick } from 'vue';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import AppLayout from './AppLayout.vue';

const current = vi.hoisted(() => ({}));
const listeners = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { on: (name, listener) => ((listeners[name] = listener), () => {}) },
    usePage: () => current,
}));

beforeEach(() => vi.stubGlobal('document', { addEventListener: () => {} }));

const teams = [
    { id: 1, name: 'Acme' },
    { id: 2, name: 'Billing' },
];
const environments = [
    { uuid: 'abc', name: 'Shop', classification: 'Testing' },
    { uuid: 'def', name: 'Admin', classification: 'Production' },
];

async function openedMenu(props) {
    Object.assign(current, { url: '/', component: '', props: { team: teams[1], user: { name: 'Zoë' }, ...props } });
    const layout = mount(AppLayout);
    const linksBefore = layout.all('a');
    layout.all('button')[0].props.onClick();
    await nextTick();

    return {
        label: layout.all('button')[0].props['aria-label'],
        entries: layout
            .all('a')
            .filter((link) => !linksBefore.includes(link))
            .map(({ props }) => [props.href, props['aria-current']]),
        links: linksBefore.map(({ props }) => props.href),
    };
}

it('leads to the members of each team', async () => {
    const menu = await openedMenu({ switcher: { teams, environments: null } });

    expect(menu.label).toBe('Billing, change team');
    expect(menu.entries).toEqual([
        ['/teams/1/members', undefined],
        ['/teams/2/members', 'true'],
        ['/teams/create', undefined],
    ]);
    expect(menu.links).toEqual(['/', '/teams/2/members', '/profile']);
});

it('leads to the overview of each environment of the team, and home', async () => {
    const menu = await openedMenu({ environment: environments[0], switcher: { teams, environments } });

    expect(menu.label).toBe('Shop Testing, change environment');
    expect(menu.entries).toEqual([
        ['/environments/abc/overview', 'true'],
        ['/environments/def/overview', undefined],
    ]);
    expect(menu.links[0]).toBe('/');
});

it('offers only their profile to a user without a team', () => {
    Object.assign(current, {
        url: '/',
        component: 'Teams/Create',
        props: { team: null, switcher: { teams: [], environments: null }, user: { name: 'Zoë' } },
    });
    const layout = mount(AppLayout);

    expect(layout.all('a').map(({ props }) => props.href)).toEqual(['/profile']);
    // Only the user menu.
    expect(layout.all('button')).toHaveLength(1);
});

it('does not let the request for the last event cover the page when it fails, and only that one', () => {
    Object.assign(current, { props: { team: teams[0], user: { name: 'Zoë' }, switcher: { teams, environments: null } } });
    mount(AppLayout);
    const [own, link] = [{ only: ['receiving'] }, { only: [] }];
    [own, link].forEach((visit) => listeners.start({ detail: { visit } }));

    expect(own.onHttpException()).toBe(false);
    expect(link.onHttpException).toBeUndefined();
});
