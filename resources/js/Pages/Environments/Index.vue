<script setup>
import { Link } from '@inertiajs/vue3';
import { Plus } from 'lucide-vue-next';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppTable from '@/Components/AppTable.vue';

defineProps({
    team: { type: Object, required: true },
    environments: { type: Array, required: true },
});

const columns = [{ key: 'name', label: 'Environment' }];
</script>

<template>
    <AppPageHeader title="Environments" :subtitle="team.name">
        <AppButton :href="`/teams/${team.id}/environments/create`" :icon="Plus">New environment</AppButton>
    </AppPageHeader>

    <AppTable :columns="columns" :rows="environments" row-key="uuid" empty="No environments yet.">
        <template #name="{ row }">
            <span class="flex items-center gap-3">
                <!-- The link covers the whole row. -->
                <Link :href="`/environments/${row.uuid}/settings`" class="text-sm font-medium after:absolute after:inset-0">
                    {{ row.name }}
                </Link>
                <AppBadge>{{ row.classification }}</AppBadge>
            </span>
        </template>
    </AppTable>
</template>
