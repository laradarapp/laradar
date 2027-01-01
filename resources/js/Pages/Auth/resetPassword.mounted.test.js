// @vitest-environment mounted
import { h, nextTick, reactive } from 'vue';
import { expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import ForgotPassword from './ForgotPassword.vue';
import Login from './Login.vue';
import ResetPassword from './ResetPassword.vue';

const inertia = vi.hoisted(() => ({ form: null, flash: {} }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: { props: ['href'], render() { return h('a', { href: this.href }, this.$slots.default()); } },
    router: { on: () => () => {} },
    usePage: () => ({ flash: inertia.flash }),
    useForm: (fields) => (inertia.form = reactive({
        ...fields,
        errors: {},
        processing: false,
        reset: (...names) => names.forEach((name) => (inertia.form[name] = '')),
        post: vi.fn(),
    })),
}));

// v-model on a real input needs a DOM.
vi.mock('@/Components/Form/AppInput.vue', () => ({
    default: { props: ['label', 'modelValue', 'error'], render() { return h('input', { label: this.label }); } },
}));

const links = (page) => page.all('a').map(({ props }) => props.href);

it('leads from the login page to a reset', () => {
    expect(links(mount(Login))).toEqual(['/forgot-password']);
});

it('shows a notice on a page without a layout', async () => {
    inertia.flash = { notice: 'Your password is changed.' };

    const login = mount(Login);
    await nextTick();
    await nextTick();

    expect(login.text()).toContain('Your password is changed.');
    inertia.flash = {};
});

it('asks for an address only while mail is on', () => {
    expect(mount(ForgotPassword, { is_mail_on: true }).all('input')).toHaveLength(1);

    const page = mount(ForgotPassword, { is_mail_on: false });
    expect(page.all('input')).toEqual([]);
    expect(page.text()).toContain('Ask whoever runs it');
});

it('sends what the link holds, and offers a new link once it is refused', async () => {
    const page = mount(ResetPassword, { token: 'abc', email: 'maya@acme.example' });

    expect(page.text()).toContain('For maya@acme.example.');
    expect(inertia.form).toMatchObject({ token: 'abc', email: 'maya@acme.example' });
    expect(links(page)).toEqual(['/login']);

    inertia.form.password = 'a-long-password';
    page.all('form')[0].props.onSubmit({ preventDefault: () => {} });
    const [url, { onError }] = inertia.form.post.mock.calls[0];
    expect(url).toBe('/reset-password');

    inertia.form.errors = { email: 'This link no longer works.' };
    onError();
    await nextTick();

    expect(page.text()).toContain('This link no longer works.');
    expect(links(page)).toEqual(['/forgot-password']);
    expect(inertia.form).toMatchObject({ token: 'abc', password: '' });
});
