// @vitest-environment mounted
import { nextTick } from 'vue';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import AppToast from './AppToast.vue';

const inertia = vi.hoisted(() => ({ page: { flash: {} }, listeners: new Set() }));

vi.mock('@inertiajs/vue3', () => ({
    router: {
        on(event, listener) {
            expect(event).toBe('flash');
            inertia.listeners.add(listener);

            return () => inertia.listeners.delete(listener);
        },
    },
    usePage: () => inertia.page,
}));

async function flash(data) {
    inertia.listeners.forEach((listener) => listener({ detail: { flash: data } }));
    await nextTick();
}

beforeEach(() => vi.useFakeTimers());
afterEach(() => {
    vi.useRealTimers();
    inertia.page = { flash: {} };
    inertia.listeners.clear();
});

it('shows a notice for ten seconds, and the same one again', async () => {
    const toast = mount(AppToast);
    expect(toast.all('div')[0].props.role).toBe('status');
    expect(toast.text()).toBe('');

    for (const ignored of [1, 2]) {
        await flash({ notice: 'Acme is created.' });
        expect(toast.text(), ignored).toBe('Acme is created.');

        vi.advanceTimersByTime(9_999);
        await nextTick();
        expect(toast.text()).toBe('Acme is created.');

        vi.advanceTimersByTime(1);
        await nextTick();
        expect(toast.text()).toBe('');
    }
});

it('shows the notice of the page it opens with, until it is closed', async () => {
    inertia.page = { flash: { notice: 'Saved.' } };
    const toast = mount(AppToast);
    expect(toast.text()).toBe('Saved.');

    toast.all('button')[0].props.onClick();
    await nextTick();
    expect(toast.text()).toBe('');

    toast.unmount();
    expect(inertia.listeners.size).toBe(0);
});

it('shows nothing for other data', async () => {
    const toast = mount(AppToast);
    await flash({ secret: 'x' });

    expect(toast.text()).toBe('');
});
