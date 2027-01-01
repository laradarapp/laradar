// @vitest-environment mounted
import { h, nextTick, reactive } from 'vue';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import TwoFactorCard from './TwoFactorCard.vue';

const inertia = vi.hoisted(() => ({ forms: [], visits: [] }));

vi.mock('@inertiajs/vue3', () => ({
    Link: { render: () => null },
    useForm(fields) {
        const visit = (method) => (url, options) => inertia.visits.push({ method, url, ...options });
        const form = reactive({
            ...fields,
            errors: {},
            processing: false,
            reset: () => Object.assign(form, fields),
            clearErrors: () => (form.errors = {}),
            post: visit('post'),
            delete: visit('delete'),
        });
        inertia.forms.push(form);

        return form;
    },
}));

// v-model on a real input needs a DOM.
vi.mock('@/Components/Form/AppInput.vue', () => ({
    default: { props: ['label', 'modelValue', 'error'], render() { return h('input', { label: this.label }); } },
}));

const focused = (page) => ['div', 'input'].flatMap((type) => page.all(type)).filter(({ isFocused }) => isFocused);

const on = { since: '2026-02-02T09:30:00Z', recovery_codes_left: 6, recovery_codes_total: 8 };
const secret = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

function open(twoFactor) {
    const page = mount(TwoFactorCard, { twoFactor });
    const textOf = (node) => node.text + node.children.map(textOf).join('');

    return {
        page,
        text: () => page.text().replace(/\s+/g, ' '),
        press: (label) => {
            page.all('button').find((node) => textOf(node).trim() === label).props.onClick();

            return nextTick();
        },
        submit: () => page.all('form')[0].props.onSubmit({ preventDefault: () => {} }),
        labels: () => page.all('button').map((node) => textOf(node).trim()),
    };
}

// The server's answer to the last request.
function answer(flash) {
    const { onFlash, onSuccess, onFinish } = inertia.visits.at(-1);
    onFlash(flash);
    onSuccess?.();
    onFinish();

    return nextTick();
}

beforeEach(() => {
    inertia.forms = [];
    inertia.visits = [];
});

it('says whether it is on, since when, and how many codes are left', () => {
    const { text, labels } = open(on);

    expect(text()).toContain('On since 2 February 2026');
    expect(text()).toContain('6 of 8 recovery codes unused');
    expect(labels()).toEqual(['New recovery codes', 'Turn off']);
    expect(open(null).text()).toContain('Off');
    expect(open(null).labels()).toEqual(['Turn on']);
});

it.each([
    [null, 'Turn on', 'Turn on', 'post', '/profile/two-factor'],
    [on, 'New recovery codes', 'Make new codes', 'post', '/profile/recovery-codes'],
    [on, 'Turn off', 'Turn off', 'delete', '/profile/two-factor'],
])('asks for the password first: %#', async (twoFactor, button, confirm, method, url) => {
    const { page, press, submit, labels } = open(twoFactor);

    await press(button);

    expect(inertia.visits).toEqual([]);
    expect(page.all('input').map(({ props }) => props.label)).toEqual(['Your password']);
    expect(labels()).toEqual([confirm, 'Cancel']);

    submit();

    expect(inertia.visits).toEqual([expect.objectContaining({ method, url })]);
});

it('keeps the setup after a wrong code, and then shows the recovery codes until they are saved', async () => {
    const { page, press, submit, text, labels } = open(null);
    await press('Turn on');
    submit();
    await answer({ two_factor_setup: { secret, qr_code: '<svg></svg>' } });

    const shown = 'ABCD EFGH IJKL MNOP QRST UVWX YZ23 4567';
    expect(text()).toContain(shown);
    expect(focused(page).map(({ props }) => props.autocomplete)).toEqual(['one-time-code']);
    expect(page.all('div').some(({ props }) => props.innerHTML === '<svg></svg>')).toBe(true);

    submit();
    const [, confirmation] = inertia.forms;
    expect(inertia.visits.at(-1)).toMatchObject({ method: 'post', url: '/profile/two-factor/confirmation' });
    // A refusal has no flash data.
    confirmation.errors = { code: 'That code is wrong.' };
    inertia.visits.at(-1).onFinish();
    await nextTick();

    expect(text()).toContain(shown);
    expect(text()).toContain('That code is wrong.');

    submit();
    await answer({ recovery_codes: ['aaaa-bbbb-cccc-dddd', 'eeee-ffff-gggg-hhhh'] });

    expect(text()).not.toContain(shown);
    expect(text()).toContain('aaaa-bbbb-cccc-dddd');
    expect(focused(page).map(({ props }) => props['aria-label'])).toEqual(['Recovery codes']);

    await press('I have saved them');

    expect(text()).not.toContain('aaaa-bbbb-cccc-dddd');
    // Not the question for the password again.
    expect(labels()).toEqual(['Turn on']);
});

it('copies the recovery codes, one on each line', async () => {
    const writeText = vi.fn().mockResolvedValue();
    vi.stubGlobal('navigator', { clipboard: { writeText } });
    const { press, submit, labels } = open(on);
    await press('New recovery codes');
    submit();
    await answer({ recovery_codes: ['aaaa', 'bbbb'] });

    await press('Copy the recovery codes');
    await nextTick();

    expect(writeText).toHaveBeenCalledWith('aaaa\nbbbb');
    expect(labels()).toContain('Copied the recovery codes');
});
