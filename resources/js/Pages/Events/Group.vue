<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppTable from '@/Components/AppTable.vue';
import AppStackTrace from '@/Components/AppStackTrace.vue';
import AppWorkTable from '@/Components/AppWorkTable.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { drillDown, workTables } from '@/composables/drillDown.js';
import { executionHref } from '@/composables/execution.js';
import { formatCount, formatNumberOf } from '@/composables/formatCount.js';
import { formatExactTime } from '@/composables/formatTime.js';
import { useFiguresRequest } from '@/composables/useFiguresRequest.js';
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

// Here, and not in the tables: their request can end before the figures arrive, which is when the tables appear.
const hasFailed = Object.fromEntries(
    ['callers', 'queries', 'outgoing_requests'].map((prop) => [prop, useFiguresRequest(prop, () => props[prop] === undefined)]),
);

const { isOpen, opened: openedRow, hasFailed: hasOpenFailed, toggle, retry, alsoAsk } = useOpenRow(props);
// null where nothing leads to the trace of an exception.
const openLabel = ({ open, time }) => (open ? `Stack trace of the exception at ${formatExactTime(new Date(time))}` : null);

const title = computed(() => (props.group ? definition.value.nameOf(props.group) : definition.value.group));
const back = computed(() => ({
    href: changeQuery(`/environments/${page.props.environment.uuid}/${props.type}`, { period: props.period.value }),
    label: `All ${definition.value.title.toLowerCase()}`,
}));

// Two events can be equal in every column, so each is known by its place on the page.
const rows = computed(() => props.table.rows.map((row, id) => ({ id, ...row })));

const linked = computed(() => definition.value.columns.filter(({ leadsTo }) => leadsTo));

const count = computed(() => {
    const { total, last_page: lastPage, per_page: perPage } = props.table;
    const reachable = lastPage * perPage;

    return total > reachable
        ? `Showing the first ${formatCount(reachable)} of ${formatCount(total)}`
        : formatNumberOf(total, definition.value.lines);
});
</script>

<template>
    <AppEventPage
        :title="title"
        :noun="definition.noun"
        :source="definition.source"
        :figures="definition.figureCount ?? 5"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
        :back="back"
        :addition="group ? definition.additionOf(group) : null"
        :also-ask="['group', ...alsoAsk]"
    >
        <!-- The title cuts it off, or does not have it. -->
        <pre
            v-if="definition.whole && group"
            class="max-h-60 shrink-0 overflow-y-auto rounded-lg border border-line bg-surface p-4 font-mono text-xs leading-relaxed break-words whitespace-pre-wrap"
            tabindex="0"
            :aria-label="definition.whole.label"
            >{{ definition.whole.of(group) }}</pre
        >
        <AppFigureCard
            :title="definition.chartTitle(period.value)"
            :figures="definition.figures(summary, period.value, true)"
            :chart="chart"
            :width="period.width"
            :series="definition.series"
        />
        <AppWorkTable
            v-for="work in workTables(definition)"
            :key="work.prop"
            :table="work"
            :work="props[work.prop]"
            :has-failed="hasFailed[work.prop].value"
            :note="group ? definition.covers?.(group) : null"
            :period="period.value"
        />
        <AppTable
            :columns="definition.columns"
            :rows="rows"
            row-key="id"
            empty="These events are no longer stored."
            :query="query"
            :paging="table"
            :noun="definition.lines"
            :open-label="type === 'exceptions' ? openLabel : null"
            :is-open="(id) => Boolean(rows[id].open) && isOpen(rows[id].open)"
            @toggle="(id) => toggle(rows[id].open)"
        >
            <template #heading>
                <div class="flex h-11 items-center justify-between border-b border-line px-4">
                    <h2 class="text-sm font-semibold">All {{ definition.lines[1] }}</h2>
                    <p class="text-xs text-ink-muted" aria-live="polite">{{ count }}</p>
                </div>
            </template>
            <template v-for="{ key, format, leadsTo } in linked" :key="key" #[key]="{ row }">
                <Link
                    v-if="row.execution"
                    :href="executionHref(page.props.environment.uuid, row.execution.id, period.value)"
                    class="block truncate text-accent-ink hover:underline"
                    :title="leadsTo(row)"
                    >{{ format(row[key]) }}</Link
                >
                <template v-else>{{ format(row[key]) }}</template>
            </template>
            <template #detail>
                <AppStackTrace :opened="openedRow" :has-failed="hasOpenFailed" @retry="retry" />
            </template>
            <template #message="{ row }">
                <span class="block truncate" :title="row.message">{{ row.message }}</span>
            </template>
        </AppTable>

        <template v-if="group === null" #empty>
            <section class="flex h-140 flex-col items-center justify-center gap-4 rounded-lg border border-line bg-surface text-center">
                <h2 class="text-lg font-semibold">Nothing is stored for this {{ definition.group.toLowerCase() }}</h2>
                <p class="w-130 text-[13px] text-ink-muted">
                    Its events may be older than Laradar keeps them, or the address belongs to another environment.
                </p>
            </section>
        </template>
    </AppEventPage>
</template>
