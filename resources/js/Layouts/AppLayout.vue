<script setup>
import { computed, provide, ref, shallowRef, useTemplateRef, watch } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Activity, Archive, Bell, Bug, Clock, Database, ExternalLink, House, Layers, LayoutDashboard, Mail, Plus, ScrollText, Settings, Siren, Terminal, Users } from '@lucide/vue';
import AppLogo from '@/Components/AppLogo.vue';
import AppMenu from '@/Components/AppMenu.vue';
import AppNavItem from '@/Components/AppNavItem.vue';
import AppPipelineBanner from '@/Components/AppPipelineBanner.vue';
import AppToast from '@/Components/AppToast.vue';
import AppUserMenu from '@/Components/AppUserMenu.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { executionTypes } from '@/composables/execution.js';
import { describeReceiving, receivingDots } from '@/composables/receiving.js';
import { useFiguresRequest } from '@/composables/useFiguresRequest.js';

const page = usePage();
const main = useTemplateRef('main');
// null for a user without a team, who can only create one and change their profile.
const team = computed(() => page.props.team);
const environment = computed(() => page.props.environment);
const switcher = computed(() => page.props.switcher);
const pipeline = computed(() => page.props.pipeline);

// What ClickHouse lacks arrives after each page. Until then the last answer counts, or the warning would flicker from one page
// to the next. null, when nobody knows, and a pipeline without anything to ask about both end it.
const missing = ref([]);
watch(
    () => (pipeline.value ? pipeline.value.missing : null),
    (answer) => {
        if (answer !== undefined) {
            missing.value = answer ?? [];
        }
    },
    { immediate: true },
);
const hasWarning = computed(
    () =>
        Boolean(pipeline.value) &&
        (pipeline.value.behind !== null || pipeline.value.quarantined > 0 || pipeline.value.isFull || missing.value.length > 0),
);

// A failure of either request must not cover the page.
const isReceivingUnknown = useFiguresRequest('receiving', () => page.props.receiving === undefined);
useFiguresRequest('pipeline.missing', () => pipeline.value?.missing === undefined);

// Whether the environment receives events. It arrives after the page too, and until then the last answer about the same environment
// counts. Before the first one, and when nobody knows, there is nothing to say.
const lastAnswer = shallowRef({});
watch(
    () => [environment.value?.uuid, page.props.receiving, isReceivingUnknown.value],
    ([uuid, answer, isUnknown]) => {
        if (answer !== undefined || isUnknown || uuid !== lastAnswer.value.uuid) {
            lastAnswer.value = { uuid, answer };
        }
    },
    { immediate: true },
);
const receiving = computed(() => {
    const { uuid, answer } = lastAnswer.value;

    if (!environment.value || uuid !== environment.value.uuid || !answer) {
        return null;
    }

    const { state, text } = describeReceiving(answer.last_event_at);

    return { dot: receivingDots[state], text: state === 'receiving' ? 'Receiving events' : text };
});
// For the top bar, which each page fills with its own title and actions.
provide('receiving', receiving);

const teamInitial = computed(() => [...team.value.name.trim()][0]?.toUpperCase());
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

// A page about one group, user or execution belongs to the page with all of them. What an execution was arrives after the page.
const parentPath = computed(
    () =>
        ({
            'Events/Group': page.props.type,
            'Events/User': 'users',
            'Events/Execution': executionTypes[page.props.execution?.type]?.path,
        })[page.component],
);
const isActive = ({ path, component, leadsTo }) => [component, leadsTo].includes(page.component) || parentPath.value === path;

const isTeamPage = computed(() => ['Teams/Members', 'Teams/Delete'].includes(page.component));

const tile = (isCurrent) => [
    'flex size-9 items-center justify-center rounded-md',
    isCurrent ? 'bg-rail-active text-rail-ink' : 'text-rail-muted hover:text-rail-ink',
];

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
            { label: 'Alerts', path: 'alerts', component: 'Alerts/Index', icon: Siren },
            { label: 'Settings', path: 'settings', component: 'Environments/Settings', leadsTo: 'Environments/Delete', icon: Settings },
        ],
    },
];
</script>

<template>
    <div class="flex min-h-screen">
        <!-- Without the address of the link, which would then be that of the page. -->
        <a
            href="#main"
            class="sr-only rounded-md border border-line bg-surface text-[13px] font-semibold text-accent-ink shadow-lg focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-40 focus:px-3 focus:py-2"
            @click.prevent="main.focus()"
            >Skip to the content</a
        >
        <!-- Above the content, which its menus cover. -->
        <nav
            class="sticky top-0 z-30 flex h-screen w-14 shrink-0 flex-col items-center gap-1.5 border-r border-rail-active bg-rail py-3"
            aria-label="Main"
        >
            <AppLogo mark-only class="my-1.5 text-rail-accent [--logo-beam:var(--rail-accent)]" />
            <template v-if="team">
                <Link
                    href="/"
                    :class="tile(page.component === 'Environments/Index')"
                    :aria-current="page.component === 'Environments/Index' ? 'page' : undefined"
                    aria-label="Home"
                    title="Home"
                >
                    <House class="size-[18px]" :stroke-width="1.8" aria-hidden="true" />
                </Link>
                <AppMenu on-rail :label="`${team.name}, change team`" :items="teams">
                    {{ teamInitial }}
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
                <Link
                    v-if="environment"
                    :href="hrefOf(groups[0].items[0])"
                    :class="tile(true)"
                    aria-current="true"
                    :aria-label="`${environment.name} ${environment.classification}`"
                    :title="`${environment.name} ${environment.classification}`"
                >
                    <LayoutDashboard class="size-[18px]" :stroke-width="1.8" aria-hidden="true" />
                </Link>
                <Link
                    :href="`/teams/${team.id}/members`"
                    :class="tile(isTeamPage)"
                    :aria-current="isTeamPage ? 'page' : undefined"
                    aria-label="Team members"
                    title="Team members"
                >
                    <Users class="size-[18px]" :stroke-width="1.8" aria-hidden="true" />
                </Link>
            </template>
            <AppUserMenu class="mt-auto" :name="page.props.user.name" :email="page.props.user.email" />
        </nav>

        <!-- Only the navigation scrolls, or it would cut off the menu above it. -->
        <div v-if="environment" class="sticky top-0 z-20 flex h-screen w-60 shrink-0 flex-col border-r border-line bg-sidebar text-[13px]">
            <AppMenu
                class="h-14 shrink-0 border-b border-line"
                :label="`${environment.name} ${environment.classification}, change environment`"
                :items="environments"
            >
                <span class="min-w-0 leading-tight">
                    <span class="block truncate font-semibold" :title="environment.name">{{ environment.name }}</span>
                    <span class="mt-0.5 flex items-center gap-1.5 text-xs text-ink-muted">
                        <span class="size-1.5 shrink-0 rounded-full" :class="receiving?.dot ?? 'invisible'" aria-hidden="true" />
                        <span class="truncate">{{ environment.classification }}</span>
                    </span>
                </span>
            </AppMenu>
            <nav class="flex flex-1 flex-col gap-px overflow-y-auto p-2" aria-label="Environment">
                <template v-for="{ heading, items } in groups" :key="heading">
                    <h2 v-if="heading" class="px-2 pt-3.5 pb-1 text-[11px] font-medium text-ink-faint">{{ heading }}</h2>
                    <AppNavItem
                        v-for="item in items"
                        :key="item.path"
                        :href="hrefOf(item)"
                        :icon="item.icon"
                        :active="isActive(item)"
                    >
                        {{ item.label }}
                    </AppNavItem>
                </template>
            </nav>
        </div>

        <!-- AppPageHeader puts itself at the top. -->
        <main id="main" ref="main" tabindex="-1" class="flex min-w-0 flex-1 flex-col gap-4 px-6 pb-6 outline-none">
            <AppPipelineBanner
                v-if="hasWarning || page.props.unchecked"
                :behind="pipeline?.behind ?? null"
                :quarantined="pipeline?.quarantined ?? 0"
                :is-full="pipeline?.isFull"
                :missing="missing"
                :unchecked="page.props.unchecked"
            />
            <slot />
        </main>
        <AppToast />
    </div>
</template>
