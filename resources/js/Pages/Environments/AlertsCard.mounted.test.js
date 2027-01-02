// @vitest-environment mounted
import { h, nextTick, reactive } from 'vue';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import AlertsCard from './AlertsCard.vue';

const inertia = vi.hoisted(() => ({ put: null, form: null }));

vi.mock('@inertiajs/vue3', () => ({
    router: { put: (...visit) => inertia.put(...visit) },
    useForm: (fields) => (inertia.form = reactive({ ...fields, errors: {}, processing: false, put: vi.fn() })),
}));

// v-model on a real input needs a DOM. A function, because the mocks are made before anything else here.
function field(type) {
    return {
        default: {
            inheritAttrs: false,
            props: ['label', 'modelValue', 'error', 'description'],
            emits: ['update:modelValue'],
            render() {
                const { label, modelValue: value, error } = this;

                return h('input', { type, label, value, error, set: (to) => this.$emit('update:modelValue', to) }, [this.description, error]);
            },
        },
    };
}
vi.mock('@/Components/Form/AppInput.vue', () => field('text'));
vi.mock('@/Components/Form/AppCheckbox.vue', () => field('checkbox'));

const rules = [
    { trigger: 'new_exception', is_on: true, threshold: 1 },
    { trigger: 'no_events', is_on: false, threshold: 24 },
];

function open(changes) {
    const props = reactive({
        environment: { uuid: 'abc' },
        alerts: { is_subscribed: false, is_mail_on: true, includes_messages: false, rules, ...changes },
    });
    const page = mount({ render: () => h(AlertsCard, props) });

    return { page, props, input: (label) => page.all('input').find((node) => node.props.label === label).props };
}

beforeEach(() => (inertia.put = vi.fn()));

it('saves the own switch at once, and shows afterwards what is stored', async () => {
    const { props, input } = open();
    const mine = () => input('Send me alerts of this environment');

    mine().set(true);
    await nextTick();
    expect(mine().value).toBe(true);
    const [url, data, options] = inertia.put.mock.lastCall;
    expect([url, data]).toEqual(['/environments/abc/alert-subscription', { is_on: true }]);

    // It failed.
    await options.onFinish({ interrupted: false });
    await nextTick();
    expect(mine().value).toBe(false);

    mine().set(true);
    props.alerts.is_subscribed = true;
    await inertia.put.mock.lastCall[2].onFinish({ interrupted: false });
    await nextTick();
    expect(mine().value).toBe(true);
    expect(inertia.form.put).not.toHaveBeenCalled();
});

it('says what stands in the way while there is no mail', () => {
    expect(open({ is_mail_on: false }).page.text()).toContain('Nothing is sent until mail is set up');
    expect(open().page.text()).not.toContain('Nothing is sent until');
});

it('sends the rules of everybody together, and shows each error beside its field', async () => {
    const { page, input } = open();

    input('Times it occurred').set('5');
    input('No events').set(true);
    page.all('form')[0].props.onSubmit({ preventDefault: () => {} });

    expect(inertia.form.put).toHaveBeenCalledWith('/environments/abc/alerts', expect.anything());
    expect(inertia.form.rules).toEqual({ new_exception: { is_on: true, threshold: '5' }, no_events: { is_on: true, threshold: '24' } });
    expect(inertia.put).not.toHaveBeenCalled();

    inertia.form.errors['rules.no_events.threshold'] = 'Too much.';
    await nextTick();
    expect(input('Hours of silence').error).toBe('Too much.');
    expect(input('Times it occurred').error).toBe(undefined);
});
