// @vitest-environment mounted
import { h, nextTick, reactive } from 'vue';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import Show from './Show.vue';

const inertia = vi.hoisted(() => ({ forms: [] }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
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

beforeEach(() => (inertia.forms = []));

it('asks for the password only once the address differs', async () => {
    const page = mount(Show, { profile: { name: 'Maya', email: 'maya@acme.example' }, two_factor: null });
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
