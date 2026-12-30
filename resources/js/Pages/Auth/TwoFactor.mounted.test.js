// @vitest-environment mounted
import { h, nextTick, reactive } from 'vue';
import { expect, it, vi } from 'vitest';
import AppCodeInput from '@/Components/Form/AppCodeInput.vue';
import { mount } from '@/testing/mount.js';
import TwoFactor from './TwoFactor.vue';

const inertia = vi.hoisted(() => ({ form: null }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    useForm: (fields) => (inertia.form = reactive({
        ...fields,
        errors: {},
        processing: false,
        reset: () => Object.assign(inertia.form, fields),
        clearErrors: vi.fn(),
    })),
}));

vi.mock('@/Components/AppToast.vue', () => ({ default: { render: () => null } }));

// v-model on a real input needs a DOM.
vi.mock('@/Components/Form/AppInput.vue', () => ({
    default: { props: ['label', 'modelValue', 'error'], render() { return h('input', { label: this.label }); } },
}));

it('draws what is typed, pasted and deleted in its boxes', async () => {
    const value = reactive({ code: '' });
    const page = mount(() => h(AppCodeInput, { modelValue: value.code, 'onUpdate:modelValue': (code) => (value.code = code) }));
    const [input] = page.all('input');
    const type = async (text) => {
        const target = { value: text };
        input.props.onInput({ target });
        await nextTick();

        // The input itself must never show something else than the boxes.
        expect(target.value).toBe(value.code);

        return page.all('span').map(({ children }) => children.map(({ text: digit }) => digit).join(''));
    };

    expect(page.all('span')).toHaveLength(6);
    expect(await type('4')).toEqual(['4', '', '', '', '', '']);
    expect(await type('4x')).toEqual(['4', '', '', '', '', '']);
    expect(await type('123 456')).toEqual(['1', '2', '3', '4', '5', '6']);
    expect(value.code).toBe('123456');
    expect(await type('1234567')).toEqual(['1', '2', '3', '4', '5', '6']);
    expect(await type('12345')).toEqual(['1', '2', '3', '4', '5', '']);
});

it('puts the cursor into the code only where a page asks for that', () => {
    const [onItsPage] = mount(TwoFactor).all('input');
    const [elsewhere] = mount(AppCodeInput, { modelValue: '' }).all('input');

    expect(onItsPage.isFocused).toBe(true);
    expect(elsewhere.isFocused).toBeUndefined();
});

it('swaps the code for a recovery code, and forgets what was typed', async () => {
    const page = mount(TwoFactor);
    const swap = () => (page.all('button').at(-1).props.onClick(), nextTick());
    inertia.form.code = '123';

    await swap();

    expect(page.all('input').map(({ props }) => props.label)).toEqual(['Recovery code']);
    expect(inertia.form.code).toBe('');
    expect(page.text()).toContain('Use a code from your app instead');

    await swap();

    expect(page.all('input')[0].props.autocomplete).toBe('one-time-code');
});
