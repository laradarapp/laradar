<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Activity, Archive, Bell, Bug, Clock, Database, ExternalLink, Layers, LayoutDashboard, Mail, Plus, ScrollText, Server, Settings, Terminal, User, Users } from '@lucide/vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppLogo from '@/Components/AppLogo.vue';
import AppMenu from '@/Components/AppMenu.vue';
import AppNavItem from '@/Components/AppNavItem.vue';
import AppPipelineBanner from '@/Components/AppPipelineBanner.vue';
import AppToast from '@/Components/AppToast.vue';
import AppUserMenu from '@/Components/AppUserMenu.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { describeReceiving, receivingDots } from '@/composables/receiving.js';
import { useFiguresRequest } from '@/composables/useFiguresRequest.js';

const page = usePage();
// null for a user without a team, who can only create one and change their profile.
const team = computed(() => page.props.team);
const environment = computed(() => page.props.environment);
const switcher = computed(() => page.props.switcher);
const pipeline = computed(() => page.props.pipeline);

// Whether the environment receives events. It arrives after the page. While it loads, and when nobody knows, there is
// nothing to say.
const receiving = computed(() => {
    const lastEvent = page.props.receiving;

    if (!environment.value || !lastEvent) {
        return null;
    }

    const { state, text } = describeReceiving(lastEvent.last_event_at);

    return { dot: receivingDots[state], text: state === 'receiving' ? 'Receiving events' : text };
});
// Its failure must not cover the page.
useFiguresRequest('receiving', () => page.props.receiving === undefined);

const teams = computed(() =>
    switcher.value.teams.map(({ id, name }) => ({ href: `/teams/${id}/members`, label: name, active: id === team.value.id })),
);
const environments = computed(() =>
    switcher.value.environments.map(({ uuid, name, classification }) => ({
        href: `/environments/${uuid}/overview`,
        label: name,
        badge: classification,
        active: uuid === environment.value.uuid,
    })),
);

// Moving to another event page keeps the period, and nothing that belongs to the page itself.
const period = computed(() => new URLSearchParams(page.url.split('?')[1]).get('period'));

function hrefOf({ path, component }) {
    const isEventPage = component.startsWith('Events/');

    return changeQuery(`/environments/${environment.value.uuid}/${path}`, { period: isEventPage ? period.value : null });
}

const groups = [
    { heading: null, items: [{ label: 'Overview', path: 'overview', component: 'Events/Overview', icon: LayoutDashboard }] },
    {
        heading: 'Web',
        items: [
            { label: 'Requests', path: 'requests', component: 'Events/Requests', icon: Activity },
            { label: 'Queries', path: 'queries', component: 'Events/Queries', icon: Database },
            { label: 'Outgoing requests', path: 'outgoing-requests', component: 'Events/OutgoingRequests', icon: ExternalLink },
            { label: 'Cache', path: 'cache', component: 'Events/Cache', icon: Archive },
        ],
    },
    {
        heading: 'Background',
        items: [
            { label: 'Jobs', path: 'jobs', component: 'Events/Jobs', icon: Layers },
            { label: 'Commands', path: 'commands', component: 'Events/Commands', icon: Terminal },
            { label: 'Scheduled tasks', path: 'scheduled-tasks', component: 'Events/ScheduledTasks', icon: Clock },
        ],
    },
    {
        heading: 'Messages',
        items: [
            { label: 'Mail', path: 'mail', component: 'Events/Mail', icon: Mail },
            { label: 'Notifications', path: 'notifications', component: 'Events/Notifications', icon: Bell },
        ],
    },
    {
        heading: 'Problems',
        items: [
            { label: 'Exceptions', path: 'exceptions', component: 'Events/Exceptions', icon: Bug },
            { label: 'Logs', path: 'logs', component: 'Events/Logs', icon: ScrollText },
        ],
    },
    { heading: 'People', items: [{ label: 'Users', path: 'users', component: 'Events/Users', icon: Users }] },
    {
        heading: 'Environment',
        items: [
            { label: 'Settings', path: 'settings', component: 'Environments/Settings', leadsTo: 'Environments/Delete', icon: Settings },
        ],
    },
];
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <header class="flex h-13 items-center justify-between bg-topbar px-5 text-[13px] text-topbar-ink">
            <div class="flex items-center gap-4">
                <AppLogo class="[--logo-beam:var(--topbar-accent)]" />
                <span v-if="team" class="h-5 w-px bg-topbar-line" />
                <div v-if="team" class="flex items-center gap-2">
                    <template v-if="environment">
                        <Link href="/" class="text-topbar-muted hover:text-topbar-ink">{{ team.name }}</Link>
                        <span class="text-topbar-line" aria-hidden="true">/</span>
                        <AppMenu :label="`${environment.name} ${environment.classification}, change environment`" :items="environments">
                            <span class="font-medium">{{ environment.name }}</span>
                            <AppBadge on-top-bar>{{ environment.classification }}</AppBadge>
                        </AppMenu>
                    </template>
                    <AppMenu v-else :label="`${team.name}, change team`" :items="teams">
                        <span class="font-medium">{{ team.name }}</span>
                        <template #footer>
                            <Link
                                href="/teams/create"
                                class="mt-1 flex items-center gap-2 border-t border-line px-3 pt-2.5 pb-1.5 -outline-offset-2 hover:bg-nav-active"
                            >
                                <Plus class="size-3.5 text-ink-muted" :stroke-width="1.8" aria-hidden="true" />
                                Create a team
                            </Link>
                        </template>
                    </AppMenu>
                </div>
            </div>
            <div class="flex items-center gap-3">
                <p v-if="receiving" class="flex items-center gap-3 text-xs text-topbar-muted">
                    {{ receiving.text }}
                    <span class="size-[7px] rounded-full" :class="receiving.dot" aria-hidden="true" />
                </p>
                <AppUserMenu :name="page.props.user.name" />
            </div>
        </header>

        <div class="flex flex-1">
            <nav class="w-56 shrink-0 border-r border-line bg-sidebar" aria-label="Main">
                <template v-if="environment">
                    <template v-for="{ heading, items } in groups" :key="heading">
                        <h2 v-if="heading" class="px-4 pt-4 pb-1.5 text-[11px] font-medium text-ink-faint">{{ heading }}</h2>
                        <AppNavItem
                            v-for="item in items"
                            :key="item.path"
                            :href="hrefOf(item)"
                            :icon="item.icon"
                            :active="[item.component, item.leadsTo].includes(page.component)"
                        >
                            {{ item.label }}
                        </AppNavItem>
                    </template>
                </template>
                <template v-else>
                    <template v-if="team">
                        <AppNavItem href="/" :icon="Server" :active="page.component === 'Environments/Index'">Environments</AppNavItem>
                        <AppNavItem
                            :href="`/teams/${team.id}/members`"
                            :icon="Users"
                            :active="['Teams/Members', 'Teams/Delete'].includes(page.component)"
                        >
                            Members
                        </AppNavItem>
                    </template>
                    <h2 class="px-4 pt-4 pb-1.5 text-[11px] font-medium text-ink-faint">Account</h2>
                    <AppNavItem href="/profile" :icon="User" :active="page.component === 'Profile/Show'">Profile</AppNavItem>
                </template>
            </nav>
            <main class="flex min-w-0 flex-1 flex-col gap-4 px-8 py-6">
                <AppPipelineBanner v-if="pipeline" :behind="pipeline.behind" :quarantined="pipeline.quarantined" />
                <slot />
            </main>
        </div>
        <AppToast />
    </div>
</template>
