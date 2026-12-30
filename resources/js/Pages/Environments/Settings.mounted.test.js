// @vitest-environment mounted
import { h, nextTick } from 'vue';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import Settings from './Settings.vue';

const inertia = vi.hoisted(() => ({ post: null }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { post: (...visit) => inertia.post(...visit) },
    useForm: (fields) => ({ ...fields, errors: {}, processing: false }),
}));

// v-model on a real input needs a DOM.
vi.mock('@/Components/Form/AppInput.vue', () => ({ default: { render: () => h('input') } }));

const token = `ldr_${'x'.repeat(44)}last`;
const environment = { uuid: 'abc', name: 'Shop', classification: 'Production' };

function open(props) {
    const page = mount(Settings, { environment, can_delete: false, token, rotation: null, ...props });
    const [dialog] = page.all('dialog');
    Object.assign(dialog, { showModal: vi.fn(), close: vi.fn() });
    const textOf = (node) => node.text + node.children.map(textOf).join('');
    const button = (text) => page.all('button').find((node) => textOf(node).includes(text));

    return { page, dialog, press: (text) => button(text).props.onClick() };
}

beforeEach(() => {
    inertia.post = vi.fn();
});

it('asks before it rotates, and says that the watcher needs the new token', async () => {
    const { page, dialog, press } = open();
    expect(page.text()).toContain('Restart the watcher with the new token afterwards.');

    press('Rotate');
    await nextTick();

    expect(dialog.showModal).toHaveBeenCalledOnce();
    expect(inertia.post).not.toHaveBeenCalled();

    press('Rotate token');

    expect(inertia.post).toHaveBeenCalledWith('/environments/abc/token', {}, expect.anything());
});

it('says when and by whom it was last rotated, if ever', () => {
    const at = '2026-03-14T09:30:00Z';

    expect(open().page.text()).not.toContain('Last rotated');
    expect(open({ rotation: { at, by: 'Maya Okonkwo' } }).page.text()).toContain('Last rotated 14 March 2026 by Maya Okonkwo.');
    expect(open({ rotation: { at, by: null } }).page.text()).toContain('Last rotated 14 March 2026.');
});

it('offers a new token when the old one can no longer be read', () => {
    const { page, press } = open({ token: null });

    expect(page.text()).toContain('This token can no longer be shown. Rotate it to get a new one.');
    expect(page.text()).not.toContain('Copy');
    press('Rotate');
});

it('leads to the deletion only somebody who may delete', () => {
    const links = (canDelete) => open({ can_delete: canDelete }).page.all('a').map(({ props }) => props.href);

    expect(links(false)).toEqual([]);
    expect(links(true)).toEqual(['/environments/abc/delete']);
});

it('copies the hidden token, and shows it when the browser refuses', async () => {
    const writeText = vi.fn().mockResolvedValue();
    vi.stubGlobal('navigator', { clipboard: { writeText } });
    const { page, press } = open();

    await press('Copy');
    await nextTick();

    expect(writeText).toHaveBeenCalledWith(token);
    expect(page.text()).toContain('Copied');
    expect(page.text()).not.toContain(token);

    writeText.mockRejectedValue(new Error());
    await press('Copied');
    await nextTick();

    expect(page.text()).toContain(token);
});
