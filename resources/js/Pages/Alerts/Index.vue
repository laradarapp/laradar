<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import { Settings } from '@lucide/vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppTable from '@/Components/AppTable.vue';
import { describeFinding } from '@/composables/alerts.js';
import { formatAgo } from '@/composables/formatTime.js';

const props = defineProps({
    environment: { type: Object, required: true },
    // { at, is_current }: when everything was last checked, or null, and whether that is recent enough
    checked: { type: Object, required: true },
    query: { type: Object, required: true },
    // { rows, total, page, per_page }
    table: { type: Object, required: true },
});

const columns = [
    { key: 'what', label: 'What', takesRest: true },
    { key: 'trigger', label: 'Alert', cell: 'text-ink-secondary' },
    { key: 'figure', label: 'Count', align: 'right', cell: 'font-semibold' },
    { key: 'hour', label: 'Hour', cell: 'text-xs text-ink-muted' },
    { key: 'told', label: 'Told' },
];
const rows = computed(() => props.table.rows.map((row) => describeFinding(row, props.environment.uuid)));

const lastCheck = computed(() => (props.checked.at ? formatAgo(new Date(props.checked.at)).toLowerCase() : 'never'));
// An empty list must not read as "no problems" when nobody looked.
const empty = computed(() =>
    props.checked.is_current
        ? 'Nothing found. New exceptions, failed jobs and tasks, 5xx responses and silence are watched.'
        : 'Nothing is being checked at the moment, so this list says nothing about problems.',
);
</script>

<template>
    <AppPageHeader title="Alerts" :subtitle="`${environment.name}, ${environment.classification}`">
        <AppButton variant="secondary" size="small" :icon="Settings" :href="`/environments/${environment.uuid}/settings#alerts`">
            Alert settings
        </AppButton>
    </AppPageHeader>

    <p class="text-[13px]" :class="checked.is_current ? 'text-ink-muted' : 'font-medium text-warning-ink'">
        Last checked: {{ lastCheck }}.
        <template v-if="!checked.is_current">
            Nothing is being checked. Is <code class="font-mono text-xs">php artisan laradar:notify</code> running on the server?
        </template>
    </p>

    <AppTable
        :columns="columns"
        :rows="rows"
        row-key="id"
        :empty="empty"
        row-class="min-h-[59px]"
        :query="query"
        :paging="table"
        :noun="['alert', 'alerts']"
    >
        <template #what="{ row }">
            <Link :href="row.href" class="block truncate font-medium text-accent-ink -outline-offset-2 hover:underline" :title="row.what">{{ row.what }}</Link>
            <span class="mt-0.5 block truncate text-xs text-ink-muted" :title="row.place">{{ row.place }}</span>
        </template>
        <template #told="{ row }">
            <AppBadge v-if="row.told" :tone="row.told.tone">{{ row.told.text }}</AppBadge>
            <!-- Or the table would fall back to the value. -->
            <span v-else />
        </template>
    </AppTable>
</template>
