<script setup>
import { computed } from 'vue';
import AppEventChart from '@/Components/AppEventChart.vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
import AppTable from '@/Components/AppTable.vue';
import { comparePeriods } from '@/composables/comparePeriods.js';
import { countColumn, mainColumn, troubleColumn } from '@/composables/eventColumns.js';
import { formatHeadline } from '@/composables/formatCount.js';
import { formatShare } from '@/composables/formatPercent.js';
import { formatAgo } from '@/composables/formatTime.js';
import { periods as names } from '@/composables/periods.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    query: { type: Object, required: true },
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    table: { type: [Object, null], default: undefined },
});

const figures = computed(() => {
    const { users, previous, requests, all_requests: allRequests } = props.summary;

    return [
        { label: 'Active users', value: formatHeadline(users), note: comparePeriods(users, previous, props.period.value) },
        {
            label: 'Requests by users',
            value: formatHeadline(requests),
            note: `${formatShare(requests, allRequests)} of all requests`,
        },
    ];
});

const series = [{ key: 'users', label: 'Active users', colour: '--chart-bar' }];

const columns = [
    { key: 'name', label: 'User', sortable: true },
    { key: 'id', label: 'User ID', class: 'w-[276px]', sortable: true },
    mainColumn('total', 'Requests', 'w-28'),
    troubleColumn('exceptions', 'Exceptions', 'w-28'),
    {
        ...countColumn('last_seen', 'Last seen', 'w-[136px]'),
        cell: 'text-xs text-ink-muted',
        format: (time) => formatAgo(new Date(time)),
    },
];
</script>

<template>
    <AppEventPage
        title="Users"
        noun="active users"
        source="User"
        :figures="2"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
    >
        <AppSummaryStrip :figures="figures" />
        <AppEventChart
            :title="`Active users per ${names[period.value].unit}`"
            :chart="chart"
            :width="period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="table.rows"
            row-key="id"
            empty="No user matches this search."
            row-class="h-[59px]"
            :query="query"
            :paging="table"
            :noun="['user', 'users']"
            search-label="Search by name or email"
        >
            <template #name="{ row }">
                <span class="block truncate font-medium" :title="row.name">{{ row.name }}</span>
                <span v-if="row.username" class="block truncate text-xs text-ink-muted" :title="row.username">{{ row.username }}</span>
            </template>
            <template #id="{ row }">
                <span class="block truncate font-mono text-xs text-ink-muted" :title="row.id">{{ row.id }}</span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
