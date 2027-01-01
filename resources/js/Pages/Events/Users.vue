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
import { useKept } from '@/composables/useKept.js';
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

const { kept, shown } = useKept(props);
const { isOpen, openRow, toggle, retry, alsoAsk } = useOpenRow(props);

const figures = computed(() => {
    const { users, previous, requests, all_requests: allRequests } = shown.value.summary;

    return [
        { label: 'Active users', value: formatHeadline(users), note: comparePeriods(users, previous, shown.value.period.value) },
        {
            label: 'Requests by users',
            value: formatHeadline(requests),
            note: `${formatShare(requests, allRequests)} of all requests`,
        },
    ];
});

const series = [{ key: 'users', label: 'Active users', colour: '--chart-bar' }];

const columns = [
    { key: 'name', label: 'User', takesRest: true, sortable: true },
    { key: 'id', label: 'User ID', canBeLong: true, sortable: true },
    mainColumn('total', 'Requests'),
    troubleColumn('exceptions', 'Exceptions'),
    agoColumn('last_seen', 'Last seen'),
];
</script>

<template>
    <AppEventPage
        title="Users"
        noun="active users"
        source="User"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
        :kept="kept"
        :also-ask="alsoAsk"
    >
        <AppFigureCard
            :title="`Active users per ${names[shown.period.value].unit}`"
            :figures="figures"
            :chart="shown.chart"
            :width="shown.period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="shown.table.rows"
            row-key="group"
            empty="No user matches this search."
            row-class="min-h-[59px]"
            :query="shown.query"
            :paging="shown.table"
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
                    v-bind="openRow"
                    @retry="retry"
                />
            </template>
        </AppTable>
    </AppEventPage>
</template>
