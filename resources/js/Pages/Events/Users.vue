<script setup>
import { computed } from 'vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppOpenedGroup from '@/Components/AppOpenedGroup.vue';
import AppTable from '@/Components/AppTable.vue';
import { comparePeriods } from '@/composables/comparePeriods.js';
import { drillDown } from '@/composables/drillDown.js';
import { agoColumn, mainColumn, troubleColumn } from '@/composables/eventColumns.js';
import { formatHeadline } from '@/composables/formatCount.js';
import { formatShare } from '@/composables/formatPercent.js';
import { periods as names } from '@/composables/periods.js';
import { useOpenRow } from '@/composables/useOpenRow.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    query: { type: Object, required: true },
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    table: { type: [Object, null], default: undefined },
    // of the open row, if there is one
    opened: { type: [Object, null], default: undefined },
});

const { isOpen, opened: openedRow, hasFailed, toggle, retry, alsoAsk } = useOpenRow(props);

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
    agoColumn('last_seen', 'Last seen', 'w-[136px]'),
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
        :also-ask="alsoAsk"
    >
        <AppFigureCard
            :title="`Active users per ${names[period.value].unit}`"
            :figures="figures"
            :chart="chart"
            :width="period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="table.rows"
            row-key="group"
            empty="No user matches this search."
            row-class="h-[59px]"
            :query="query"
            :paging="table"
            :noun="['user', 'users']"
            search-label="Search by name or email"
            :is-open="isOpen"
            :open-label="(row) => `Latest events of ${drillDown.users.nameOf(row)}`"
            @toggle="toggle"
        >
            <template #name="{ row }">
                <span class="block truncate font-medium" :title="row.name">{{ row.name }}</span>
                <span v-if="row.username" class="block truncate text-xs text-ink-muted" :title="row.username">{{ row.username }}</span>
            </template>
            <template #id="{ row }">
                <span class="block truncate font-mono text-xs text-ink-muted" :title="row.id">{{ row.id }}</span>
            </template>
            <template #detail="{ row }">
                <!-- The id of the user is a column here, and the address of their page holds its hash. -->
                <AppOpenedGroup
                    type="users"
                    :row="{ ...row, id: row.group }"
                    :opened="openedRow"
                    :has-failed="hasFailed"
                    :period="period"
                    @retry="retry"
                />
            </template>
        </AppTable>
    </AppEventPage>
</template>
