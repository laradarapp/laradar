<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppTable from '@/Components/AppTable.vue';

defineProps({
    // where a new environment goes
    team: { type: Object, required: true },
    // of every team of the user, each with the name of its `team`
    environments: { type: Array, required: true },
});

const page = usePage();
const hasSeveralTeams = computed(() => page.props.switcher.teams.length > 1);

const columns = [{ key: 'name', label: 'Environment' }];
</script>

<template>
    <AppPageHeader title="Environments" :subtitle="hasSeveralTeams ? 'All of your teams' : team.name">
        <AppButton :href="`/teams/${team.id}/environments/create`" :icon="Plus">New environment</AppButton>
    </AppPageHeader>

    <AppTable :columns="columns" :rows="environments" row-key="uuid" row-class="h-[57px]" empty="No environments yet.">
        <template #name="{ row }">
            <span class="flex flex-col gap-0.5 leading-tight">
                <span class="flex items-center gap-3">
                    <!-- The link covers the whole row. -->
                    <Link :href="`/environments/${row.uuid}/overview`" class="text-sm font-medium after:absolute after:inset-0">
                        {{ row.name }}
                    </Link>
                    <AppBadge>{{ row.classification }}</AppBadge>
                </span>
                <span v-if="hasSeveralTeams" class="text-xs text-ink-muted">{{ row.team }}</span>
            </span>
        </template>
    </AppTable>
</template>
