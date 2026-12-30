import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import Index from './Index.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: {},
    usePage: () => ({ url: '/teams/1/environments' }),
}));

it('opens an environment at its overview', async () => {
    const props = { team: { id: 1, name: 'Acme' }, environments: [{ uuid: 'abc', name: 'Shop', classification: 'Testing' }] };

    expect(await renderToString(createSSRApp({ render: () => h(Index, props) }))).toContain('href="/environments/abc/overview"');
});
