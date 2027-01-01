// @vitest-environment mounted
import { h, nextTick } from 'vue';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import { choice } from '@/composables/theme.js';
import AppMenu from './AppMenu.vue';
import AppUserMenu from './AppUserMenu.vue';

vi.mock('@inertiajs/vue3', () => ({ Link: (props, { slots }) => h('a', props, slots.default()) }));

let clicked;

beforeEach(() => {
    clicked = new Set();
    vi.stubGlobal('document', {
        addEventListener: (_, listener) => clicked.add(listener),
        removeEventListener: (_, listener) => clicked.delete(listener),
    });
});

const items = [
    { href: '/teams/1/members', label: 'Acme', active: false },
    { href: '/teams/2/members', label: 'Billing', badge: 'Testing', active: true },
];

describe.each([
    ['AppMenu', () => mount(AppMenu, { label: 'Acme, change team', items })],
    ['AppMenu on the rail', () => mount(AppMenu, { label: 'Acme, change team', items, onRail: true })],
    ['AppUserMenu', () => mount(AppUserMenu, { name: 'Maya Okonkwo', email: 'maya@acme.test' })],
])('%s', (_, open) => {
    let menu;
    let button;
    let root;

    beforeEach(async () => {
        menu = open();
        [button] = menu.all('button');
        [root] = menu.all('div');
        // A click on a link is inside, and anything else is outside.
        root.contains = (target) => target === 'inside';

        expect(menu.all('a')).toHaveLength(0);
        button.props.onClick();
        await nextTick();
        expect(menu.all('a')).not.toHaveLength(0);
        expect(button.props['aria-expanded']).toBe(true);
    });

    it('closes with its button', async () => {
        button.props.onClick();
        await nextTick();

        expect(menu.all('a')).toHaveLength(0);
    });

    it('closes with Escape', async () => {
        root.props.onKeydown({ key: 'a' });
        await nextTick();
        expect(menu.all('a')).not.toHaveLength(0);

        root.props.onKeydown({ key: 'Escape' });
        await nextTick();
        expect(menu.all('a')).toHaveLength(0);
        expect(button.isFocused).toBe(true);
    });

    it('leaves the focus alone when Escape closes nothing', async () => {
        button.props.onClick();
        await nextTick();
        root.props.onKeydown({ key: 'Escape' });

        expect(button.isFocused).toBeUndefined();
    });

    it('closes when the focus leaves it, and not when there is none', async () => {
        for (const relatedTarget of ['inside', null]) {
            root.props.onFocusout({ relatedTarget });
            await nextTick();
            expect(menu.all('a')).not.toHaveLength(0);
        }

        root.props.onFocusout({ relatedTarget: 'outside' });
        await nextTick();
        expect(menu.all('a')).toHaveLength(0);
        expect(button.isFocused).toBeUndefined();
    });

    it('closes with a click outside, and stops listening when it is gone', async () => {
        clicked.forEach((listener) => listener({ target: 'inside' }));
        await nextTick();
        expect(menu.all('a')).not.toHaveLength(0);

        clicked.forEach((listener) => listener({ target: 'outside' }));
        await nextTick();
        expect(menu.all('a')).toHaveLength(0);

        menu.unmount();
        expect(clicked.size).toBe(0);
    });
});

it('marks the current entry, and closes when one is chosen', async () => {
    const menu = mount(AppMenu, { label: 'Acme, change team', items }, { footer: () => 'Create a team' });
    menu.all('button')[0].props.onClick();
    await nextTick();

    expect(menu.all('a').map(({ props }) => [props.href, props['aria-current']])).toEqual([
        ['/teams/1/members', undefined],
        ['/teams/2/members', 'true'],
    ]);
    expect(menu.text()).toContain('Billing Testing');
    expect(menu.text()).toContain('Create a team');

    menu.all('div')[1].props.onClick();
    await nextTick();
    expect(menu.all('a')).toHaveLength(0);
});

it('says who is signed in, and leads to their settings and out', async () => {
    const menu = mount(AppUserMenu, { name: 'maya Okonkwo', email: 'maya@acme.test' });
    expect(menu.text().trim()).toBe('M');

    menu.all('button')[0].props.onClick();
    await nextTick();
    expect(menu.text()).toContain('maya Okonkwo').toContain('maya@acme.test');
    const [settings, logOut] = menu.all('a');
    expect([settings.props.href, logOut.props.href, logOut.props.method]).toEqual(['/profile', '/logout', 'post']);

    settings.props.onClick();
    await nextTick();
    expect(menu.all('a')).toHaveLength(0);
});

describe('the theme', () => {
    beforeEach(() => {
        document.documentElement = { dataset: {} };
        vi.stubGlobal('window', { localStorage: { setItem() {}, removeItem() {} } });
        choice.value = 'light';
    });
    afterEach(() => (choice.value = 'system'));

    it('is chosen in the menu, which marks it and stays open', async () => {
        const menu = mount(AppUserMenu, { name: 'Maya Okonkwo', email: 'maya@acme.test' });
        const [toggle] = menu.all('button');
        toggle.props.onClick();
        await nextTick();
        const themes = () =>
            menu
                .all('button')
                .filter(({ props }) => 'aria-pressed' in props)
                .map(({ props }) => [props['aria-label'], props['aria-pressed']]);
        expect(themes()).toEqual([
            ['Light', true],
            ['Dark', false],
            ['System', false],
        ]);

        menu.all('button').find(({ props }) => props['aria-label'] === 'Dark').props.onClick();
        await nextTick();
        expect(themes()).toEqual([
            ['Light', false],
            ['Dark', true],
            ['System', false],
        ]);
        expect(document.documentElement.dataset.theme).toBe('dark');
        expect(toggle.props['aria-expanded']).toBe(true);
    });
});
