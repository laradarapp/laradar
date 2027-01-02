// @vitest-environment mounted
import { h, nextTick, reactive } from 'vue';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import Show from './Show.vue';

const inertia = vi.hoisted(() => ({ forms: [], delete: null }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    router: { delete: (...visit) => inertia.delete(...visit) },
    useForm: (fields) => {
        const form = reactive({ ...fields, errors: {}, processing: false, put: vi.fn(), reset: vi.fn() });
        inertia.forms.push(form);

        return form;
    },
}));

// It has tests of its own.
vi.mock('./TwoFactorCard.vue', () => ({ default: { render: () => null } }));

// v-model on a real input needs a DOM.
vi.mock('@/Components/Form/AppInput.vue', () => ({
    default: { props: ['label', 'modelValue', 'error'], render() { return h('input', { label: this.label }); } },
}));

beforeEach(() => Object.assign(inertia, { forms: [], delete: vi.fn() }));

const profile = { name: 'Maya', email: 'maya@acme.example' };
const open = (alerts = { environments: 0, is_mail_on: true }) => mount(Show, { profile, two_factor: null, alerts });

it('asks for the password only once the address differs', async () => {
    const page = open();
    const [details] = inertia.forms;
    const asks = () => page.all('input').some(({ props }) => props.label === 'Your password');

    expect(asks()).toBe(false);

    details.name = 'Maya Okonkwo';
    details.email = ' MAYA@acme.example';
    await nextTick();
    expect(asks()).toBe(false);

    details.email = 'new@acme.example';
    await nextTick();
    expect(asks()).toBe(true);
});

it('switches off all alerts, and offers that only to somebody who gets any', () => {
    const buttons = (page) => page.all('button').filter((node) => node.props.onClick && node.props.type === 'button');

    expect(buttons(open())).toHaveLength(0);
    expect(open().text()).toContain('You get no alerts.');

    const page = open({ environments: 2, is_mail_on: false });
    expect(page.text()).toContain('the alerts of 2 environments by mail. Nothing is sent until mail is set up');
    expect(open({ environments: 1, is_mail_on: true }).text()).toContain('the alerts of 1 environment by mail.').not.toContain('Nothing is sent');

    buttons(page)[0].props.onClick({});
    expect(inertia.delete).toHaveBeenCalledWith('/profile/alert-subscriptions', expect.anything());
});
