import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import Index from './Index.vue';

const current = vi.hoisted(() => ({}));

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    router: {},
    usePage: () => current,
}));

function render(teams) {
    Object.assign(current, { url: '/', props: { switcher: { teams } } });
    const props = {
        team: { id: 1, name: 'Acme' },
        environments: [{ uuid: 'abc', name: 'Shop', classification: 'Testing', team: 'Billing' }],
    };

    return renderToString(createSSRApp({ render: () => h(Index, props) }));
}

it('opens an environment at its overview, and creates one in the current team', async () => {
    const html = await render([{ id: 1, name: 'Acme' }]);

    expect(html).toContain('href="/environments/abc/overview"');
    expect(html).toContain('href="/teams/1/environments/create"');
});

it('names the team of each environment once there are several', async () => {
    expect(await render([{ id: 1 }])).not.toContain('Billing');
    expect(await render([{ id: 1 }, { id: 2 }])).toContain('Billing');
});
