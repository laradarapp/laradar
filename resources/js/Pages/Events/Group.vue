<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppTable from '@/Components/AppTable.vue';
import AppStackTrace from '@/Components/AppStackTrace.vue';
import AppWorkTable from '@/Components/AppWorkTable.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { drillDown, eventHref, workTables } from '@/composables/drillDown.js';
import { formatLength } from '@/composables/formatCount.js';
import { formatExactTime } from '@/composables/formatTime.js';
import { useKept } from '@/composables/useKept.js';
import { useOpenRow } from '@/composables/useOpenRow.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    // one of those in drillDown.js
    type: { type: String, required: true },
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    query: { type: Object, required: true },
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    table: { type: [Object, null], default: undefined },
    // The columns that name it. null when nothing is stored of it, or nothing can be read.
    group: { type: [Object, null], default: undefined },
    // What ran its events, or what it ran itself: { rows, total }, in a request of their own. Which of them there are depends on
    // the type.
    callers: { type: [Object, null], default: undefined },
    queries: { type: [Object, null], default: undefined },
    outgoing_requests: { type: [Object, null], default: undefined },
    // { id, frames } of the open exception, if there is one. Other events do not open.
    opened: { type: [Object, null], default: undefined },
});

const page = usePage();
const definition = computed(() => drillDown[props.type]);
const { kept, shown } = useKept(props);

// Here, and not in the tables: their request can end before the figures arrive, which is when the tables appear.
const work = Object.fromEntries(['callers', 'queries', 'outgoing_requests'].map((prop) => [prop, useKept(props, [prop])]));

const { isOpen, openRow, toggle, retry, alsoAsk } = useOpenRow(props);
// null where nothing leads to the trace of an exception.
const openLabel = ({ open, time }) => (open ? `Stack trace of the exception at ${formatExactTime(new Date(time))}` : null);

const title = computed(() => (shown.value.group ? definition.value.nameOf(shown.value.group) : definition.value.group));
const back = computed(() => ({
    href: changeQuery(`/environments/${page.props.environment.uuid}/${props.type}`, { period: props.period.value }),
    label: `All ${definition.value.title.toLowerCase()}`,
}));

// Two events can be equal in every column, so each is known by its place on the page.
const rows = computed(() => shown.value.table.rows.map((row, id) => ({ id, ...row })));

const linked = computed(() => definition.value.columns.filter(({ leadsTo }) => leadsTo));
const hrefOf = (column, row) => eventHref(column, row, page.props.environment.uuid, props.period.value);
</script>

<template>
    <AppEventPage
        :title="title"
        :noun="definition.noun"
        :source="definition.source"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
        :kept="kept"
        :back="back"
        :addition="shown.group ? definition.additionOf(shown.group) : null"
        :also-ask="['group', ...alsoAsk]"
    >
        <!-- The title cuts it off, or does not have it. -->
        <pre
            v-if="definition.whole && shown.group"
            class="max-h-60 shrink-0 overflow-y-auto rounded-lg border border-line bg-surface p-4 font-mono text-xs leading-relaxed break-words whitespace-pre-wrap"
            tabindex="0"
            role="region"
            :aria-label="definition.whole.label"
            >{{ definition.whole.of(shown.group) }}</pre
        >
        <AppFigureCard
            :title="definition.chartTitle(shown.period.value)"
            :figures="definition.figures(shown.summary, shown.period.value, true)"
            :chart="shown.chart"
            :width="shown.period.width"
            :series="definition.series"
        />
        <AppWorkTable
            v-for="workTable in workTables(definition)"
            :key="workTable.prop"
            :table="workTable"
            :work="work[workTable.prop].shown.value[workTable.prop]"
            :has-failed="work[workTable.prop].hasFailed.value"
            :is-old="work[workTable.prop].kept.value !== null"
            :note="shown.group ? definition.covers?.(shown.group) : null"
            :period="period.value"
        />
        <AppTable
            :columns="definition.columns"
            :rows="rows"
            row-key="id"
            empty="These events are no longer stored."
            :query="shown.query"
            :paging="shown.table"
            :noun="definition.lines"
            :open-label="type === 'exceptions' ? openLabel : null"
            :is-open="(id) => Boolean(rows[id].open) && isOpen(rows[id].open)"
            @toggle="(id) => toggle(rows[id].open)"
        >
            <template #heading>
                <div class="flex h-11 items-center justify-between border-b border-line px-4">
                    <h2 class="text-sm font-semibold">All {{ definition.lines[1] }}</h2>
                    <p class="text-xs text-ink-muted" aria-live="polite">{{ formatLength(shown.table, definition.lines) }}</p>
                </div>
            </template>
            <template v-for="column in linked" :key="column.key" #[column.key]="{ row }">
                <Link
                    v-if="hrefOf(column, row)"
                    :href="hrefOf(column, row)"
                    class="block truncate text-accent-ink hover:underline"
                    :title="column.leadsTo(row)"
                    >{{ column.format(row[column.key]) }}</Link
                >
                <template v-else>{{ column.format(row[column.key]) }}</template>
            </template>
            <template #detail="{ row }">
                <AppStackTrace :message="row.message" :opened="openRow.opened" :has-failed="openRow.hasFailed" :is-old="openRow.isOld" @retry="retry" />
            </template>
            <template #message="{ row }">
                <span class="block truncate" :title="row.message">{{ row.message }}</span>
            </template>
        </AppTable>

        <template v-if="shown.group === null" #empty>
            <section class="flex h-140 flex-col items-center justify-center gap-4 rounded-lg border border-line bg-surface text-center">
                <h2 class="text-lg font-semibold">Nothing is stored for this {{ definition.group.toLowerCase() }}</h2>
                <p class="w-130 text-[13px] text-ink-muted">
                    Its events may be older than Laradar keeps them, or the address belongs to another environment.
                </p>
            </section>
        </template>
    </AppEventPage>
</template>
