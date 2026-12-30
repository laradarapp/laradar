<script setup>
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppTable from '@/Components/AppTable.vue';
import { formatNumberOf } from '@/composables/formatCount.js';
import { formatDate } from '@/composables/formatTime.js';

defineProps({
    team: { type: Object, required: true },
    members: { type: Array, required: true },
});

const roles = { owner: 'Owner', member: 'Member' };

const columns = [
    { key: 'name', label: 'Member', class: 'w-[377px]' },
    { key: 'role', label: 'Role', class: 'w-[162px]', cell: 'text-ink-secondary', format: (role) => roles[role] },
    { key: 'has_two_factor', label: 'Two-factor', class: 'w-[142px]', cell: 'text-ink-secondary' },
    {
        key: 'joined_at',
        label: 'Joined',
        cell: 'text-ink-secondary',
        format: (time) => (time === null ? '–' : formatDate(new Date(time))),
    },
    { key: 'actions', label: '', align: 'right' },
];
</script>

<template>
    <AppPageHeader title="Members" :subtitle="team.name" />

    <AppTable :columns="columns" :rows="members" row-key="id" row-class="h-[57px]" empty="No members.">
        <template #heading>
            <div class="flex h-[46px] items-center justify-between border-b border-line px-5">
                <h2 class="text-sm font-semibold">{{ formatNumberOf(members.length, ['member', 'members']) }}</h2>
                <p class="text-xs text-ink-muted">Owners manage members. A team always keeps one owner.</p>
            </div>
        </template>
        <template #name="{ row }">
            <span class="flex flex-col gap-0.5 leading-tight">
                <span class="font-medium">{{ row.name }}</span>
                <span class="text-xs text-ink-muted">{{ row.email }}</span>
            </span>
        </template>
        <template #has_two_factor="{ row }">
            <span class="flex items-center gap-2">
                <span class="size-1.5 rounded-full" :class="row.has_two_factor ? 'bg-ok' : 'bg-warning'" aria-hidden="true" />
                {{ row.has_two_factor ? 'On' : 'Off' }}
            </span>
        </template>
        <template #actions="{ row }">
            <span v-if="row.is_you" class="font-medium text-ink-faint">You</span>
        </template>
    </AppTable>
</template>
