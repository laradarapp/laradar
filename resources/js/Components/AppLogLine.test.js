import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import AppLogLine from './AppLogLine.vue';

vi.mock('@inertiajs/vue3', () => ({ Link: { render: () => null } }));

beforeEach(() => vi.stubEnv('TZ', 'UTC'));
afterEach(() => vi.unstubAllEnvs());

const render = (props) => renderToString(createSSRApp({ render: () => h(AppLogLine, { level: 'error', message: 'SQLSTATE', ...props }) }));
const line = { time: '2026-03-14T14:02:11.482123Z', level: 'error', message: 'SQLSTATE[HY000]\n  insert <b>', context: [{ key: 'user.token', value: '[redacted]' }] };

it('shows the whole message, the level, the exact time and the context', async () => {
    const html = await render({ opened: { id: 'log.1.0', line } });

    expect(html).toMatch(/<p class="[^"]*break-words whitespace-pre-wrap">SQLSTATE\[HY000\]\n {2}insert &lt;b&gt;<\/p>/);
    expect(html).toContain('>Error<').toContain('14 Mar 14:02:11.482').toContain('user.token').toContain('[redacted]');
});

it('says when there is more of the context than it shows', async () => {
    expect(await render({ opened: { id: 'log.1.0', line: { ...line, context_is_cut: true } } })).toContain('… and more');
    expect(await render({ opened: { id: 'log.1.0', line: { ...line, context_is_cut: false } } })).not.toContain('and more');
});

it('shows what the row above has of it until the line is there, and only then', async () => {
    const loading = await render({});
    expect(loading).toContain('>Error<').toContain('>SQLSTATE</p>').toContain('role="status"');

    expect(await render({ opened: { id: 'log.1.0', line: { ...line, message: 'Whole' } } })).not.toContain('SQLSTATE');
    expect(await render({ hasFailed: true })).not.toContain('SQLSTATE');
});

it.each([
    [{ opened: { id: 'log.1.0', line: null } }, 'This log line is not stored any more.'],
    [{ opened: null }, 'cannot reach its event storage, so there is no log line'],
    [{ hasFailed: true }, 'The request for this log line failed.'],
    [{}, 'role="status"'],
])('has one state for %j', async (props, expected) => {
    const html = await render(props);
    const states = ['This log line is not stored any more.', 'cannot reach its event storage, so there is no log line', 'The request for this log line failed.', 'role="status"', 'Context'];

    expect(states.filter((state) => html.includes(state))).toEqual([expected]);
});
