<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppTable from '@/Components/AppTable.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { drillDown, eventHref } from '@/composables/drillDown.js';
import { formatCount, formatLength } from '@/composables/formatCount.js';
import { useEventQuery } from '@/composables/useEventQuery.js';
import { useKept } from '@/composables/useKept.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    query: { type: Object, required: true },
    // { name, username }. null when nothing is stored of the user, or nothing can be read. The page prop `user` is the person who
    // is signed in.
    person: { type: [Object, null], default: undefined },
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    // the requests or the exceptions, as `query.list` says
    table: { type: [Object, null], default: undefined },
});

const page = usePage();
const definition = drillDown.users;
const { kept, shown } = useKept(props);

const title = computed(() => (shown.value.person ? definition.nameOf(shown.value.person) : definition.group));
const back = computed(() => ({
    href: changeQuery(`/environments/${page.props.environment.uuid}/users`, { period: props.period.value }),
    label: 'All users',
}));

const { filter } = useEventQuery();
// It arrives together with its rows, so the tab that is marked is always the one that they belong to.
const list = computed(() => definition.lists[shown.value.query.list]);
const linked = computed(() => list.value.columns.filter(({ leadsTo }) => leadsTo));
const hrefOf = (column, row) => eventHref(column, row, page.props.environment.uuid, props.period.value);

// Two events can be equal in every column, so each is known by its place on the page.
const rows = computed(() => shown.value.table.rows.map((row, id) => ({ id, ...row })));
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
        :addition="shown.person ? definition.additionOf(shown.person) : null"
        :also-ask="['person']"
    >
        <AppFigureCard
            :title="definition.chartTitle(shown.period.value)"
            :figures="definition.figures(shown.summary)"
            :chart="shown.chart"
            :width="shown.period.width"
            :series="definition.series"
        />
        <AppTable
            :columns="list.columns"
            :rows="rows"
            row-key="id"
            :empty="list.empty"
            :query="shown.query"
            :paging="shown.table"
            :noun="list.lines"
        >
            <template #heading>
                <div class="flex h-11 items-center justify-between border-b border-line px-4">
                    <nav class="flex gap-0.5 rounded-[7px] border border-line bg-segment p-[3px]" aria-label="Lists">
                        <button
                            v-for="({ label }, name) in definition.lists"
                            :key="name"
                            type="button"
                            :aria-current="name === shown.query.list ? 'true' : undefined"
                            class="flex h-[26px] items-center gap-1.5 rounded-[5px] px-3 text-xs"
                            :class="
                                name === shown.query.list
                                    ? 'bg-surface font-semibold text-ink ring-1 ring-line'
                                    : 'font-medium text-ink-muted hover:text-ink'
                            "
                            @click="filter({ list: name === 'requests' ? null : name })"
                        >
                            {{ label }}
                            <span class="font-normal text-ink-muted tabular-nums">{{ formatCount(shown.summary[name]) }}</span>
                        </button>
                    </nav>
                    <p class="text-xs text-ink-muted" aria-live="polite">{{ formatLength(shown.table, list.lines) }}</p>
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
            <template #label="{ row }">
                <span class="block truncate" :title="row.label">{{ row.label }}</span>
            </template>
            <template #message="{ row }">
                <span class="block truncate" :title="row.message">{{ row.message }}</span>
            </template>
        </AppTable>

        <template v-if="shown.person === null" #empty>
            <section class="flex h-140 flex-col items-center justify-center gap-4 rounded-lg border border-line bg-surface text-center">
                <h2 class="text-lg font-semibold">Nothing is stored for this user</h2>
                <p class="w-130 text-[13px] text-ink-muted">
                    Their events may be older than Laradar keeps them, or the address belongs to another environment.
                </p>
            </section>
        </template>
    </AppEventPage>
</template>
