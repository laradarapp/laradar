import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import AppStackTrace from './AppStackTrace.vue';

vi.mock('@inertiajs/vue3', () => ({ Link: { render: () => null } }));

const render = (props) => renderToString(createSSRApp({ render: () => h(AppStackTrace, { message: 'The beginning', ...props }) }));
const frames = [
    { file: 'app/Cart.php', line: 88, class: 'App\\Cart', function: 'total' },
    { file: 'vendor/a/b.php', line: 3, class: 'A\\B', function: 'run' },
];

it('shows the frames in order, and which are the application', async () => {
    const lines = (await render({ opened: { id: 'a', frames } })).split('<li').slice(1);

    expect(lines).toHaveLength(2);
    expect(lines[0]).toContain('title="App\\Cart-&gt;total"').toContain('app/Cart.php:88').toContain('>App<');
    expect(lines[1]).toContain('B-&gt;run').toContain('vendor/a/b.php:3').not.toContain('>App<');
});

it('shows the whole message above them, also without any', async () => {
    const message = 'No stock\n  <b>';
    expect(await render({ opened: { id: 'a', message, frames } })).toMatch(/whitespace-pre-wrap">No stock\n {2}&lt;b&gt;<\/p>.*<ol/s);
    expect(await render({ opened: { id: 'a', message, frames: [] } })).toMatch(/No stock.*No stack trace was recorded/s);
});

it('shows what the row above has of the message until the whole is there, and only then', async () => {
    expect(await render({})).toMatch(/whitespace-pre-wrap">The beginning<\/p>.*role="status"/s);
    // Without an empty line for an exception without a message.
    expect(await render({ message: '' })).not.toContain('whitespace-pre-wrap');

    expect(await render({ opened: { id: 'a', message: 'Whole', frames } })).not.toContain('The beginning');
    expect(await render({ hasFailed: true })).not.toContain('The beginning');
});

it.each([
    [{ opened: { id: 'a', message: null, frames: [] } }, 'No stack trace was recorded'],
    [{ opened: null }, 'cannot reach its event storage'],
    [{ hasFailed: true }, 'The request for this stack trace failed.'],
    [{}, 'role="status"'],
])('has one state for %j', async (props, expected) => {
    const html = await render(props);
    const states = ['No stack trace was recorded', 'cannot reach its event storage', 'The request for this stack trace failed.', 'role="status"'];

    expect(states.filter((state) => html.includes(state))).toEqual([expected]);
});
