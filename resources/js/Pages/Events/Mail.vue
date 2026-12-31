<script setup>
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppTable from '@/Components/AppTable.vue';
import { drillDown } from '@/composables/drillDown.js';
import { agoColumn, durationColumn, mainColumn } from '@/composables/eventColumns.js';

defineOptions({ inheritAttrs: false });

defineProps({
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    query: { type: Object, required: true },
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    table: { type: [Object, null], default: undefined },
});

const definition = drillDown.mail;

const columns = [
    { key: 'mailable', label: 'Mailable', sortable: true },
    mainColumn('sent', 'Sent', 'w-[122px]'),
    durationColumn('average', 'Average', 'w-[102px]'),
    durationColumn('p95', 'p95', 'w-[102px]'),
    agoColumn('last_sent', 'Last sent', 'w-[146px]'),
];
</script>

<template>
    <AppEventPage
        title="Mail"
        noun="mail"
        source="Mail"
        :figures="4"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
    >
        <AppFigureCard
            :title="definition.chartTitle(period.value)"
            :figures="definition.figures(summary, period.value)"
            :chart="chart"
            :width="period.width"
            :series="definition.series"
        />
        <AppTable
            :columns="columns"
            :rows="table.rows"
            row-key="id"
            empty="No mailable matches this search."
            :query="query"
            :paging="table"
            :noun="['mailable', 'mailables']"
            search-label="Search mailables"
        >
            <template #mailable="{ row }">
                <span v-if="row.mailable" class="block truncate font-mono text-xs" :title="row.mailable">{{ row.mailable }}</span>
                <span v-else class="text-ink-muted">No mailable</span>
            </template>
        </AppTable>
    </AppEventPage>
</template>
