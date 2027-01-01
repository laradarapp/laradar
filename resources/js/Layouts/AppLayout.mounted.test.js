// @vitest-environment mounted
import { h, nextTick, reactive } from 'vue';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import AppLayout from './AppLayout.vue';

const current = vi.hoisted(() => ({}));
const listeners = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { on: (name, listener) => ((listeners[name] = [...(listeners[name] ?? []), listener]), () => {}) },
    usePage: () => reactive(current),
}));

beforeEach(() => {
    vi.stubGlobal('document', { addEventListener: () => {}, removeEventListener: () => {} });
    Object.keys(listeners).forEach((name) => delete listeners[name]);
});

const teams = [
    { id: 1, name: 'Acme' },
    { id: 2, name: 'Billing' },
];
const environments = [
    { uuid: 'abc', name: 'Shop', classification: 'Testing' },
    { uuid: 'def', name: 'Admin', classification: 'Production' },
];

async function openedMenu(name, props) {
    Object.assign(current, { url: '/', component: '', props: { team: teams[1], user: { name: 'Zoë', email: 'zoe@acme.test' }, ...props } });
    const layout = mount(AppLayout);
    const linksBefore = layout.all('a');
    const button = layout.all('button').find((each) => each.props['aria-label'].startsWith(name));
    button.props.onClick();
    await nextTick();

    return {
        label: button.props['aria-label'],
        text: button.children.map(({ text }) => text).join('').trim(),
        entries: layout
            .all('a')
            .filter((link) => !linksBefore.includes(link))
            .map(({ props }) => [props.href, props['aria-current']]),
        links: linksBefore.map(({ props }) => props.href).filter((href) => href !== '#main'),
    };
}

it.each([
    ['outside an environment', { switcher: { teams, environments: null } }, ['/', '/teams/2/members']],
    [
        'inside an environment',
        { environment: environments[0], switcher: { teams, environments } },
        ['/', '/environments/abc/overview', '/teams/2/members'],
    ],
])('leads to the members of each team %s', async (_, props, tiles) => {
    const menu = await openedMenu('Billing', props);

    expect(menu.label).toBe('Billing, change team');
    expect(menu.text).toBe('B');
    expect(menu.entries).toEqual([
        ['/teams/1/members', undefined],
        ['/teams/2/members', 'true'],
        ['/teams/create', undefined],
    ]);
    expect(menu.links.slice(0, tiles.length)).toEqual(tiles);
});

it('leads to the overview of each environment of the team, and home', async () => {
    const menu = await openedMenu('Shop', { environment: environments[0], switcher: { teams, environments } });

    expect(menu.label).toBe('Shop Testing, change environment');
    expect(menu.entries).toEqual([
        ['/environments/abc/overview', 'true'],
        ['/environments/def/overview', undefined],
    ]);
    expect(menu.links[0]).toBe('/');
});

it('offers only their account to a user without a team', async () => {
    Object.assign(current, {
        url: '/',
        component: 'Teams/Create',
        props: { team: null, switcher: { teams: [], environments: null }, user: { name: 'Zoë', email: 'zoe@acme.test' } },
    });
    const layout = mount(AppLayout);

    expect(layout.all('a').map(({ props }) => props.href)).toEqual(['#main']);
    // Only the user menu.
    expect(layout.all('button')).toHaveLength(1);

    layout.all('button')[0].props.onClick();
    await nextTick();
    expect(layout.all('a').map(({ props }) => props.href)).toEqual(['#main', '/profile', '/logout']);
});

it('has a first link past the navigation, which gives the focus to the page', () => {
    Object.assign(current, { url: '/', component: '', props: { team: null, user: { name: 'Zoë', email: 'zoe@acme.test' } } });
    const layout = mount(AppLayout);
    const [main] = layout.all('main');
    const event = { preventDefault: vi.fn() };

    expect(layout.all('a')[0].props.href).toBe(`#${main.props.id}`);
    layout.all('a')[0].props.onClick(event);

    expect(main.isFocused).toBe(true);
    expect(event.preventDefault).toHaveBeenCalledOnce();
});

it('does not let its own requests cover the page when they fail, and only those', () => {
    Object.assign(current, { props: { team: teams[0], user: { name: 'Zoë', email: 'zoe@acme.test' }, switcher: { teams, environments: null } } });
    mount(AppLayout);
    const [receiving, missing, link] = [{ only: ['receiving'] }, { only: ['pipeline.missing'] }, { only: [] }];
    [receiving, missing, link].forEach((visit) => listeners.start.forEach((listener) => listener({ detail: { visit } })));

    expect(receiving.onHttpException()).toBe(false);
    expect(missing.onHttpException()).toBe(false);
    expect(link.onHttpException).toBeUndefined();
});

it('keeps saying that tables are missing while the next page asks again', async () => {
    const props = { team: teams[0], user: { name: 'Zoë', email: 'zoe@acme.test' }, switcher: { teams, environments: null } };
    const waiting = (missing) => ({ behind: null, quarantined: 0, missing });
    Object.assign(current, { url: '/', component: '', props: { ...props, pipeline: waiting(undefined) } });
    const layout = mount(AppLayout);
    const isSaidWith = async (pipeline) => {
        reactive(current).props = { ...props, pipeline };
        await nextTick();

        return layout.text().includes('ClickHouse lacks tables');
    };

    expect(layout.text()).not.toContain('ClickHouse lacks tables');
    expect(await isSaidWith(waiting(['query_events']))).toBe(true);
    expect(await isSaidWith(waiting(undefined))).toBe(true);
    expect(await isSaidWith(waiting([]))).toBe(false);

    // Once nothing waits, the last answer is out of date.
    expect(await isSaidWith(waiting(['query_events']))).toBe(true);
    expect(await isSaidWith(null)).toBe(false);
    expect(await isSaidWith(waiting(undefined))).toBe(false);

    // ClickHouse is down.
    expect(await isSaidWith(waiting(['query_events']))).toBe(true);
    expect(await isSaidWith(waiting(null))).toBe(false);
});

it('keeps saying whether the environment receives events while its next page asks again', async () => {
    vi.useFakeTimers({ now: new Date('2026-12-30T12:00:00Z') });
    const props = { team: teams[0], user: { name: 'Zoë', email: 'zoe@acme.test' }, switcher: { teams, environments } };
    const show = async (environment, receiving) => {
        reactive(current).props = { ...props, environment, receiving };
        await nextTick();
    };
    Object.assign(current, { url: '/', component: '', props: { ...props, environment: environments[0] } });
    const layout = mount(AppLayout);
    const isSaid = () => layout.all('span').some((element) => JSON.stringify(element.props.class ?? '').includes('bg-ok'));
    const isReceiving = { last_event_at: '2026-12-30T11:59:00Z' };
    const fail = async () => {
        for (const listener of listeners.finish) {
            await listener({ detail: { visit: { only: ['receiving'] } } });
        }
        await nextTick();
    };
    expect(isSaid()).toBe(false);

    await show(environments[0], isReceiving);
    expect(isSaid()).toBe(true);
    await show(environments[0], undefined);
    expect(isSaid()).toBe(true);

    // Another environment.
    await show(environments[1], undefined);
    expect(isSaid()).toBe(false);
    await show(environments[0], undefined);
    expect(isSaid()).toBe(false);

    // Nobody knows.
    await show(environments[0], isReceiving);
    await show(environments[0], null);
    expect(isSaid()).toBe(false);

    await show(environments[0], isReceiving);
    await show(environments[0], undefined);
    await fail();
    expect(isSaid()).toBe(false);
    await show(environments[0], isReceiving);
    expect(isSaid()).toBe(true);
    vi.useRealTimers();
});
