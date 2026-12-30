// @vitest-environment mounted
import { h, nextTick, reactive } from 'vue';
import { expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import CreateAccount from './CreateAccount.vue';
import { describeInvitation } from './describeInvitation.js';
import Join from './Join.vue';
import LogIn from './LogIn.vue';

const inertia = vi.hoisted(() => ({ form: null, post: null }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { props: ['href'], render() { return h('a', { href: this.href }, this.$slots.default()); } },
    router: { post: (...visit) => inertia.post(...visit) },
    usePage: () => ({ props: { user: { name: 'Sam' } } }),
    useForm: (fields) => (inertia.form = reactive({
        ...fields,
        errors: {},
        processing: false,
        reset: (...names) => (names.length > 0 ? names : Object.keys(fields)).forEach((name) => (inertia.form[name] = '')),
        post: vi.fn(),
    })),
}));

vi.mock('@/Components/AppToast.vue', () => ({ default: { render: () => null } }));

// v-model on a real input needs a DOM.
vi.mock('@/Components/Form/AppInput.vue', () => ({
    default: { props: ['label', 'modelValue', 'error'], render() { return h('input', { label: this.label, value: this.modelValue, error: this.error }); } },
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

it('logs in with the invited address, and shows below the password what was wrong', async () => {
    const page = mount(LogIn, { token: 'abc', invitation });
    const [email, password] = page.all('input').map(({ props }) => props);
    expect(email).toMatchObject({ value: 'sam@acme.example', readonly: '' });
    expect(password.label).toBe('Password');

    inertia.form.password = 'wrong';
    submit(page);
    const [url, { onError }] = inertia.form.post.mock.calls[0];
    expect(url).toBe('/invitations/abc/login');

    inertia.form.errors = { email: 'That does not match.' };
    onError();
    await nextTick();

    expect(page.all('input')[1].props.error).toBe('That does not match.');
    expect(inertia.form.password).toBe('');
});

it.each([
    [true, 'You are logged in as Sam.', 'Join', '/invitations/abc/membership'],
    [false, 'You are logged in with another address.', 'Log out', '/logout'],
])('offers the one thing that somebody logged in can do: %#', (isYours, text, action, url) => {
    inertia.post = vi.fn();
    const page = mount(Join, { token: 'abc', invitation, is_yours: isYours });
    expect(page.text()).toContain('sam@acme.example');
    expect(page.text()).toContain(text);

    const buttons = page.all('button');
    expect(buttons).toHaveLength(1);
    expect(buttons[0].children.map((child) => child.text).join('').trim()).toBe(action);

    buttons[0].props.onClick();
    expect(inertia.post).toHaveBeenCalledWith(url, {}, expect.anything());
});
