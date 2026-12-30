// @vitest-environment mounted
import { nextTick, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { expect, it, vi } from 'vitest';
import { mount } from '../testing/mount.js';
import AppEventPage from './AppEventPage.vue';

const listeners = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { render: () => null },
    router: {
        on(name, listener) {
            listeners[name] = listener;

            return () => delete listeners[name];
        },
        visit: vi.fn(),
    },
    usePage: () => ({ url: '/environments/1/requests' }),
}));

it('says that the figures could not be loaded when their request ends without them, and recovers', async () => {
    const props = reactive({
        title: 'Requests',
        noun: 'requests',
        source: 'Request',
        period: { value: '7D', width: 21_600, now: 1_798_600_000 },
        periods: ['1H', '24H', '7D', '14D'],
    });
    const mounted = mount(AppEventPage, props, { default: () => 'the figures' });
    const finish = async (visit) => {
        await listeners.finish({ detail: { visit: { only: ['summary', 'chart', 'table'], ...visit } } });
        await nextTick();
    };

    // The visit that opened the page, and requests that another visit replaced.
    await finish({ only: [] });
    await finish({ cancelled: true });
    await finish({ interrupted: true });
    expect(mounted.text()).not.toContain('could not be loaded');

    await finish({});
    expect(mounted.text()).toContain('Request data could not be loaded').not.toContain('storage');
    // Inertia shows no window of its own.
    expect(listeners.httpException()).toBe(false);

    mounted.all('button')[0].props.onClick();
    expect(router.visit.mock.calls[0][0]).toBe('/environments/1/requests');
    expect(router.visit.mock.calls[0][1].only).toContain('summary');
    await finish({});
    expect(mounted.text()).toContain('Request data could not be loaded');

    Object.assign(props, { summary: { events: 1 }, chart: {}, table: {} });
    await finish({});
    expect(mounted.text()).toContain('the figures').not.toContain('could not be loaded');
    expect(listeners.httpException()).toBe(true);

    mounted.unmount();
    expect(listeners).toEqual({});
});
