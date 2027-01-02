import { h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import Index from './Index.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: { on: () => () => {} },
    usePage: () => ({ url: '/environments/abc/alerts', props: {} }),
}));

const now = new Date('2027-01-02T12:00:00Z');
beforeEach(() => vi.useFakeTimers({ now }));
afterEach(() => vi.useRealTimers());

const minutesAgo = (minutes) => new Date(now - minutes * 60_000).toJSON();

async function render(checked, rows = []) {
    const html = await renderToString(
        h(Index, {
            environment: { uuid: 'abc', name: 'Shop', classification: 'Production' },
            checked,
            query: { page: 1 },
            table: { rows, total: rows.length, page: 1, per_page: 50 },
        }),
    );

    return { html, text: html.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ') };
}

it('says what is watched when nothing was found', async () => {
    const { html, text } = await render({ at: minutesAgo(1), is_current: true });

    expect(text).toContain('Last checked: 1 min ago.').toContain('Nothing found.').not.toContain('Nothing is being checked');
    expect(html.match(/<h1[^>]*tabindex="-1"/g)).toHaveLength(1);
    expect(html).toContain('/environments/abc/settings#alerts');
});

it.each([
    [{ at: minutesAgo(25), is_current: false }, 'Last checked: 25 min ago.'],
    [{ at: null, is_current: false }, 'Last checked: never.'],
])('does not let an empty list read as no problems: %j', async (checked, line) => {
    const { html, text } = await render(checked);

    expect(text).toContain(line).toContain('laradar:notify').toContain('this list says nothing about problems').not.toContain('Nothing found');
    expect(html).toContain('text-warning-ink');
});

it('leads from each row to its events, and says who was told', async () => {
    const finding = { trigger: 'new_exception', hour: '2027-01-02T11:00:00Z', data: { label: 'Fault', place: 'a.php:1', count: 2, group: 'aa' } };
    const { html, text } = await render({ at: minutesAgo(1), is_current: true }, [
        { ...finding, id: 2, told: 'failed' },
        { ...finding, id: 1, told: null },
    ]);

    expect(html.match(/href="\/environments\/abc\/exceptions\/aa"/g)).toHaveLength(2);
    expect(text).toContain('New exception').toContain('2 times').toContain('1 to 2 of 2 alerts');
    expect(text.match(/Not delivered/g)).toHaveLength(1);
    expect(text).not.toContain('[object').not.toContain('null');
});
