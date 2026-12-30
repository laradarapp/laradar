<script setup>
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppStorageUnavailable from '@/Components/AppStorageUnavailable.vue';
import AppTable from '@/Components/AppTable.vue';
import { formatDuration } from '@/composables/formatDuration.js';

defineProps({
    team: { type: Object, required: true },
    environment: { type: Object, required: true },
    // null when ClickHouse is unavailable
    requests: { type: [Array, null], required: true },
});

const columns = [
    { key: 'time', label: 'Time', class: 'w-44' },
    { key: 'method', label: 'Method', class: 'w-24' },
    { key: 'path', label: 'Route' },
    { key: 'status', label: 'Status', align: 'right', class: 'w-24' },
    { key: 'duration', label: 'Duration', align: 'right', class: 'w-28' },
];

const time = new Intl.DateTimeFormat('en-GB', {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    second: '2-digit',
});

function statusColour(status) {
    if (status >= 500) {
        return 'text-error';
    }

    return status >= 400 ? 'text-warning' : 'text-ink-secondary';
}
</script>

<template>
    <AppPageHeader title="Requests" :subtitle="`${environment.name}, ${environment.classification}`" />

    <AppStorageUnavailable v-if="requests === null" />
    <AppTable v-else :columns="columns" :rows="requests" row-key="execution_id" empty="No requests recorded yet.">
        <template #time="{ row }">
            <time :datetime="row.time" class="text-ink-muted tabular-nums">{{ time.format(new Date(row.time)) }}</time>
        </template>
        <template #method="{ row }">
            <span class="text-ink-muted">{{ row.method }}</span>
        </template>
        <template #path="{ row }">
            <span v-if="row.path" class="font-mono break-all">{{ row.path }}</span>
            <span v-else class="text-ink-muted">No matching route</span>
        </template>
        <template #status="{ row }">
            <span :class="statusColour(row.status)">{{ row.status }}</span>
        </template>
        <template #duration="{ row }">
            <span class="text-ink-muted">{{ formatDuration(row.duration) }}</span>
        </template>
    </AppTable>
</template>
