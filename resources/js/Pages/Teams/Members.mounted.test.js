// @vitest-environment mounted
import { h, nextTick } from 'vue';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import Members from './Members.vue';

const inertia = vi.hoisted(() => ({ page: { props: {} }, put: null, delete: null }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { put: (...visit) => inertia.put(...visit), delete: (...visit) => inertia.delete(...visit) },
    usePage: () => inertia.page,
}));

// v-model on a real select needs a DOM.
vi.mock('@/Components/Form/AppSelect.vue', () => ({
    default: {
        props: ['label', 'modelValue', 'options', 'hideLabel'],
        emits: ['update:modelValue'],
        render() {
            return h('select', { label: this.label, value: this.modelValue, choose: (role) => this.$emit('update:modelValue', role) });
        },
    },
}));

const member = { has_two_factor: false, joined_at: null, is_you: false };
const members = [
    { ...member, id: 7, name: 'Maya', email: 'maya@acme.example', role: 'owner', is_you: true },
    { ...member, id: 8, name: 'Rafael', email: 'rafael@acme.example', role: 'member' },
];

function open(canManage) {
    const page = mount(Members, { team: { id: 1, name: 'Acme' }, members, can_manage: canManage });
    const [dialog] = page.all('dialog');
    Object.assign(dialog, { showModal: vi.fn(), close: vi.fn() });
    const button = (text) => page.all('button').find(({ children }) => children.some((child) => child.text.includes(text)));

    return { page, dialog, press: (text) => (button(text).props.onClick(), nextTick()) };
}

beforeEach(() => {
    inertia.page = { props: {} };
    inertia.put = vi.fn();
    inertia.delete = vi.fn();
});

it('lets a member only leave', () => {
    const { page } = open(false);

    expect(page.all('select')).toHaveLength(0);
    expect(page.all('button').flatMap(({ props }) => props['aria-label'] ?? [])).toEqual(['Leave the team']);
});

it('leads only owners to the deletion of the team', () => {
    const links = (canManage) => open(canManage).page.all('a').map(({ props }) => props.href);

    expect(links(false)).toEqual([]);
    expect(links(true)).toEqual(['/teams/1/delete']);
});

it('changes a role as soon as it is chosen, and shows the stored one again after a refusal', async () => {
    const { page } = open(true);
    const [, select] = page.all('select');
    expect(select.props.label).toBe('Role of Rafael');

    select.props.choose('owner');

    expect(inertia.put).toHaveBeenCalledWith('/teams/1/members/8', { role: 'owner' }, expect.anything());

    inertia.put.mock.calls[0][2].onError();
    await nextTick();

    expect(page.all('select')[1]).not.toBe(select);
});

it.each([
    ['Remove', 'Remove Rafael from Acme?', '/teams/1/members/8'],
    ['Leave', 'Leave Acme?', '/teams/1/membership'],
])('asks before it goes on: %s', async (action, question, url) => {
    const { page, dialog, press } = open(true);

    await press(action);

    expect(dialog.showModal).toHaveBeenCalledOnce();
    expect(page.text()).toContain(question);
    expect(inertia.delete).not.toHaveBeenCalled();

    await press('Cancel');

    expect(dialog.close).toHaveBeenCalledOnce();
    expect(inertia.delete).not.toHaveBeenCalled();

    await press(action);
    page.vnodes().find(({ props }) => props?.onConfirm).props.onConfirm();
    await nextTick();

    expect(inertia.delete).toHaveBeenCalledWith(url, expect.anything());
    expect(dialog.close).toHaveBeenCalledTimes(2);
});

it('says why a change was refused', () => {
    inertia.page = { props: { errors: { member: 'A team needs at least one owner.' } } };

    expect(open(true).page.text()).toContain('A team needs at least one owner.');
});
