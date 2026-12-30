<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Activity, Server, Settings } from '@lucide/vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppLogo from '@/Components/AppLogo.vue';
import AppNavItem from '@/Components/AppNavItem.vue';
import AppPipelineBanner from '@/Components/AppPipelineBanner.vue';
import AppUserMenu from '@/Components/AppUserMenu.vue';

const page = usePage();
const team = computed(() => page.props.team);
const environment = computed(() => page.props.environment);
const pipeline = computed(() => page.props.pipeline);
</script>

<template>
    <div class="flex min-h-screen flex-col">
        <header class="flex h-13 items-center justify-between bg-topbar px-5 text-[13px] text-topbar-ink">
            <div class="flex items-center gap-4">
                <AppLogo class="[--logo-beam:var(--topbar-accent)]" />
                <span class="h-5 w-px bg-topbar-line" />
                <div class="flex items-center gap-2">
                    <Link
                        :href="`/teams/${team.id}/environments`"
                        class="hover:text-topbar-ink"
                        :class="environment ? 'text-topbar-muted' : 'font-medium'"
                    >
                        {{ team.name }}
                    </Link>
                    <template v-if="environment">
                        <span class="text-topbar-line" aria-hidden="true">/</span>
                        <span class="font-medium">{{ environment.name }}</span>
                        <AppBadge on-top-bar>{{ environment.classification }}</AppBadge>
                    </template>
                </div>
            </div>
            <AppUserMenu :name="page.props.user.name" />
        </header>

        <div class="flex flex-1">
            <nav class="w-56 shrink-0 border-r border-line bg-sidebar" aria-label="Main">
                <template v-if="environment">
                    <h2 class="px-4 pt-4 pb-1.5 text-[11px] font-medium text-ink-faint">Web</h2>
                    <AppNavItem
                        :href="`/environments/${environment.uuid}/requests`"
                        :icon="Activity"
                        :active="page.component === 'Events/Requests'"
                    >
                        Requests
                    </AppNavItem>
                    <h2 class="px-4 pt-4 pb-1.5 text-[11px] font-medium text-ink-faint">Environment</h2>
                    <AppNavItem
                        :href="`/environments/${environment.uuid}/settings`"
                        :icon="Settings"
                        :active="page.component === 'Environments/Settings'"
                    >
                        Settings
                    </AppNavItem>
                </template>
                <AppNavItem
                    v-else
                    :href="`/teams/${team.id}/environments`"
                    :icon="Server"
                    :active="page.component === 'Environments/Index'"
                >
                    Environments
                </AppNavItem>
            </nav>
            <main class="flex min-w-0 flex-1 flex-col gap-4 px-8 py-6">
                <AppPipelineBanner v-if="pipeline" :behind="pipeline.behind" :quarantined="pipeline.quarantined" />
                <slot />
            </main>
        </div>
    </div>
</template>
