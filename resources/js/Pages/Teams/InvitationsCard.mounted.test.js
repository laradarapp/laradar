// @vitest-environment mounted
import { h, nextTick, reactive } from 'vue';
import { beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import InvitationsCard from './InvitationsCard.vue';

const inertia = vi.hoisted(() => ({ form: null, delete: null }));

vi.mock('@inertiajs/vue3', () => ({
    Link: { render: () => null },
    router: { delete: (...visit) => inertia.delete(...visit) },
    useForm: (fields) => (inertia.form = reactive({
        ...fields,
        errors: {},
        processing: false,
        reset: () => Object.assign(inertia.form, fields),
        post: vi.fn(),
    })),
}));

// v-model on a real field needs a DOM.
vi.mock('@/Components/Form/AppInput.vue', () => ({ default: { render: () => h('input') } }));
vi.mock('@/Components/Form/AppSelect.vue', () => ({ default: { render: () => h('select') } }));

const link = 'https://laradar.example/invitations/abc';
const invitation = { role: 'member', invited_by: 'Maya', expires_at: new Date(Date.now() + 6.5 * 86_400_000).toJSON() };
const invitations = [
    { ...invitation, id: 1, email: 'sam@acme.example', link },
    // From before APP_KEY was lost, by somebody whose account is gone.
    { ...invitation, id: 2, email: 'noor@acme.example', invited_by: null, link: null },
    { ...invitation, id: 3, email: 'lee@acme.example', link: 'https://laradar.example/invitations/def' },
];
const roles = [{ value: 'owner', label: 'Owner' }, { value: 'member', label: 'Member' }];

const textOf = (node) => node.text + node.children.map(textOf).join('');

function open() {
    const page = mount(InvitationsCard, { team: { id: 7, name: 'Acme' }, invitations, roles });

    return { page, press: (label) => page.all('button').find((node) => (node.props['aria-label'] ?? textOf(node)) === label).props.onClick(), status: () => textOf(page.all('p').find(({ props }) => props.role === 'status')).trim() };
}

beforeEach(() => {
    inertia.delete = vi.fn();
});

it('lists the invitations', () => {
    const text = open().page.text();

    expect(text).toContain('sam@acme.example');
    expect(text).toContain('Maya');
    expect(text).toContain('In 6 days');
    expect(text).toContain('–');
});

it('sends an invitation, as a member unless something else is chosen, and empties the form', () => {
    const { page } = open();
    expect(inertia.form.role).toBe('member');

    inertia.form.email = 'lee@acme.example';
    page.all('form')[0].props.onSubmit({ preventDefault: () => {} });

    const [url, { onSuccess }] = inertia.form.post.mock.calls[0];
    expect(url).toBe('/teams/7/invitations');
    onSuccess();
    expect(inertia.form.email).toBe('');
});

it('copies a link, and offers none that cannot be read', async () => {
    const writeText = vi.fn().mockResolvedValue();
    vi.stubGlobal('navigator', { clipboard: { writeText } });
    const { page, press, status } = open();

    expect(page.text().match(/Copy link/g)).toHaveLength(2);
    await press('Copy link for sam@acme.example');
    await nextTick();

    expect(writeText).toHaveBeenCalledWith(link);
    // Only at its own row.
    expect(page.text().match(/Copied/g)).toHaveLength(1);
    expect(page.text()).not.toContain(link);
    expect(status()).toBe('The link is copied.');
});

it('shows the link when the browser does not copy', async () => {
    vi.stubGlobal('navigator', {});
    const { page, press, status } = open();

    await press('Copy link for sam@acme.example');
    await nextTick();

    expect(page.text()).toContain(link);
    expect(page.text()).not.toContain('Copied');
    expect(status()).toContain('Your browser cannot copy here.');
});

it('revokes an invitation', () => {
    open().press('Revoke the invitation of noor@acme.example');

    expect(inertia.delete).toHaveBeenCalledWith('/teams/7/invitations/2', expect.anything());
});
