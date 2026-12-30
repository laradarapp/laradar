// @vitest-environment mounted
import { h, reactive } from 'vue';
import { expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import CreateAccount from './CreateAccount.vue';
import { describeInvitation } from './describeInvitation.js';

const inertia = vi.hoisted(() => ({ form: null }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { props: ['href'], render() { return h('a', { href: this.href }, this.$slots.default()); } },
    useForm: (fields) => (inertia.form = reactive({
        ...fields,
        errors: {},
        processing: false,
        reset: (...names) => names.forEach((name) => (inertia.form[name] = '')),
        post: vi.fn(),
    })),
}));

vi.mock('@/Components/AppToast.vue', () => ({ default: { render: () => null } }));

// v-model on a real input needs a DOM.
vi.mock('@/Components/Form/AppInput.vue', () => ({
    default: { props: ['label', 'modelValue', 'error'], render() { return h('input', { label: this.label }); } },
}));

const invitation = { team: 'Acme', email: 'sam@acme.example', role: 'member', invited_by: 'Maya' };
const submit = (page) => page.all('form')[0].props.onSubmit({ preventDefault: () => {} });

it('says who invited whom, and as what', () => {
    expect(describeInvitation(invitation)).toBe('Maya invited sam@acme.example as a member.');
    expect(describeInvitation({ ...invitation, role: 'owner', invited_by: null }))
        .toBe('Somebody invited sam@acme.example as an owner.');
});

it('creates an account through the link', () => {
    const page = mount(CreateAccount, { token: 'abc', invitation });
    expect(page.text()).toContain('Join Acme');

    Object.assign(inertia.form, { name: 'Sam', password: 'short' });
    submit(page);
    const [url, { onError }] = inertia.form.post.mock.calls[0];
    expect(url).toBe('/invitations/abc/account');

    onError();
    expect(inertia.form).toMatchObject({ name: 'Sam', password: '' });
});
