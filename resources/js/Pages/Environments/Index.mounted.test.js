// @vitest-environment mounted
import { nextTick, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { expect, it, vi } from 'vitest';
import { mount } from '../../testing/mount.js';
import Index from './Index.vue';

const listeners = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (_, { slots }) => slots.default(),
    router: { on: (name, listener) => ((listeners[name] = listener), () => {}), visit: vi.fn() },
    usePage: () => ({ url: '/', props: { switcher: { teams: [{ id: 1 }] } } }),
}));

it('says that the figures could not be loaded, keeps the names, and asks for them again', async () => {
    const mounted = mount(
        Index,
        reactive({
            team: { id: 1, name: 'Acme' },
            environments: [{ uuid: 'abc', name: 'Shop', classification: 'Testing' }],
            retention_days: 30,
        }),
    );
    const visit = { only: ['figures'] };
    listeners.start({ detail: { visit } });
    await listeners.finish({ detail: { visit } });
    await nextTick();

    // No window of Inertia's over the page.
    expect(visit.onHttpException()).toBe(false);
    expect(mounted.text()).toContain('Event data could not be loaded').toContain('Shop').not.toContain('This month');

    mounted.all('button').at(-1).props.onClick();
    expect(router.visit.mock.calls[0]).toMatchObject(['/', { only: ['figures'] }]);
    mounted.unmount();
});
