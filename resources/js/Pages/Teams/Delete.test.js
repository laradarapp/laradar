import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { expect, it, vi } from 'vitest';
import Delete from './Delete.vue';

vi.mock('@inertiajs/vue3', () => ({
    Head: { render: () => null },
    Link: (props, { slots }) => h('a', props, slots.default()),
    useForm: (fields) => ({ ...fields, errors: {}, processing: false }),
}));

const environments = ['Production', 'Staging', 'Testing'].map((classification) => ({ name: 'Shop', classification }));

async function rows(props) {
    const html = await renderToString(createSSRApp({ render: () => h(Delete, { team: { id: 1, name: 'Acme' }, ...props }) }));

    return [...html.matchAll(/<dt[^>]*>(.*?)<\/dt><dd[^>]*>(.*?)<\/dd>/g)].map(([, label, text]) => [label, text]);
}

it('names everything that goes', async () => {
    expect(await rows({ environments, members: 5, invitations: 2 })).toEqual([
        ['3 environments', 'Shop Production, Shop Staging and Shop Testing. Their ingest tokens stop working straight away.'],
        ['Stored events', 'Out of reach straight away. Removing them from storage can take up to 90 days.'],
        ['5 members, 2 invitations', 'Members lose access to this team and pending invitations stop working. Accounts and other teams are not affected.'],
    ]);
});

it('leaves out what the team does not have', async () => {
    expect(await rows({ environments: [], members: 1, invitations: 0 })).toEqual([
        ['1 member', 'Members lose access to this team. Accounts and other teams are not affected.'],
    ]);
    expect((await rows({ environments: environments.slice(0, 1), members: 1, invitations: 1 })).map(([, text]) => text)).toContain(
        'Shop Production. Its ingest token stops working straight away.',
    );
});
