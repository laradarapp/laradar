// @vitest-environment mounted
import { h, nextTick } from 'vue';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { mount } from '@/testing/mount.js';
import Settings from './Settings.vue';

const inertia = vi.hoisted(() => ({ post: null }));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { post: (...visit) => inertia.post(...visit) },
    useForm: (fields) => ({ ...fields, errors: {}, processing: false }),
}));

// It has tests of its own.
vi.mock('./AlertsCard.vue', () => ({ default: { render: () => null } }));

// v-model on a real input needs a DOM.
vi.mock('@/Components/Form/AppInput.vue', () => ({ default: { render: () => h('input') } }));

const token = `ldr_${'x'.repeat(44)}last`;
const environment = { uuid: 'abc', name: 'Shop', classification: 'Production' };

function open(props) {
    const page = mount(Settings, { environment, can_delete: false, token, rotation: null, server_url: 'https://laradar.example', alerts: {}, ...props });
    const [dialog] = page.all('dialog');
    Object.assign(dialog, { showModal: vi.fn(), close: vi.fn() });
    const textOf = (node) => node.text + node.children.map(textOf).join('');
    const buttons = (text) => page.all('button').filter((node) => textOf(node).includes(text));

    return { page, dialog, press: (text, index = 0) => buttons(text).at(index).props.onClick() };
}

beforeEach(() => {
    inertia.post = vi.fn();
});
afterEach(() => vi.useRealTimers());

it('asks before it rotates, and says how the app gets the new token', async () => {
    const { page, dialog, press } = open();
    // Below the token, and in the question.
    expect(page.text().match(/change LARADAR_TOKEN in the \.env file of the app, run php artisan optimize again/g)).toHaveLength(2);
    expect(page.text().match(/restart php artisan laradar:watch\. If laradar-watcher runs as a service of its own/g)).toHaveLength(2);

    press('Rotate');
    await nextTick();

    expect(dialog.showModal).toHaveBeenCalledOnce();
    expect(inertia.post).not.toHaveBeenCalled();

    press('Rotate token');

    expect(inertia.post).toHaveBeenCalledWith('/environments/abc/token', {}, expect.anything());
});

it('says when and by whom it was last rotated, if ever', () => {
    const at = '2026-03-14T09:30:00Z';

    expect(open().page.text()).not.toContain('Last rotated');
    expect(open({ rotation: { at, by: 'Maya Okonkwo' } }).page.text()).toContain('Last rotated 14 March 2026 by Maya Okonkwo.');
    expect(open({ rotation: { at, by: null } }).page.text()).toContain('Last rotated 14 March 2026.');
});

it('offers a new token when the old one can no longer be read', () => {
    const { page, press } = open({ token: null });

    expect(page.text()).toContain('This token can no longer be shown. Rotate it to get a new one.');
    expect(page.text()).not.toContain('Copy');
    expect(page.text()).toContain('LARADAR_TOKEN=…');
    press('Rotate');
});

it('leads to the deletion only somebody who may delete', () => {
    const links = (canDelete) => open({ can_delete: canDelete }).page.all('a').map(({ props }) => props.href);

    expect(links(false)).toEqual([]);
    expect(links(true)).toEqual(['/environments/abc/delete']);
});

it('copies the hidden token, and shows it when the browser refuses', async () => {
    const writeText = vi.fn().mockResolvedValue();
    vi.stubGlobal('navigator', { clipboard: { writeText } });
    const { page, press } = open();

    await press('Copy');
    await nextTick();

    expect(writeText).toHaveBeenCalledWith(token);
    expect(page.text()).toContain('Copied');
    expect(page.text()).not.toContain(token);

    writeText.mockRejectedValue(new Error());
    await press('Copied');
    await nextTick();
    await nextTick();

    expect(page.text()).toContain(token).toContain('Your browser cannot copy here. The token is shown instead.');
});

it.each([
    [{ last_event_at: null }, ['No batch received yet.']],
    // Below the token and above the steps.
    [{ last_event_at: '2026-12-30T11:58:00Z' }, ['Last batch received 2 min ago.', 'Last batch received 2 min ago.']],
    [{ last_event_at: '2026-12-30T12:00:00Z' }, ['Last batch received just now.', 'Last batch received just now.']],
    [null, []],
    [undefined, []],
])('says whether a batch has arrived: %j', (receiving, lines) => {
    vi.useFakeTimers({ now: new Date('2026-12-30T12:00:00Z') });

    expect(open({ receiving }).page.text().match(/(No|Last) batch received[^.]*\./g) ?? []).toEqual(lines);
});

const settingsWith = (token) => `LARADAR_URL=https://laradar.example\nLARADAR_TOKEN=${token}`;

it('masks the token in the lines for the .env file, and copies them with the real one', async () => {
    const writeText = vi.fn().mockResolvedValue();
    vi.stubGlobal('navigator', { clipboard: { writeText } });
    const { page, press } = open();
    expect(page.text()).toContain(settingsWith('ldr_xxxx…last')).not.toContain(token);

    await press('Copy', -1);
    await nextTick();

    expect(writeText).toHaveBeenCalledWith(settingsWith(token));
    expect(page.text()).toContain('Copied').not.toContain(token);

    writeText.mockRejectedValue(new Error());
    await press('Copied');
    await nextTick();
    await nextTick();

    expect(page.text()).toContain(settingsWith(token)).toContain('Your browser cannot copy here.');
});
