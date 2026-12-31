<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppTable from '@/Components/AppTable.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { drillDown, eventHref } from '@/composables/drillDown.js';
import { formatLength } from '@/composables/formatCount.js';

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
    // the requests
    table: { type: [Object, null], default: undefined },
    exceptions: { type: [Object, null], default: undefined },
});

const page = usePage();
const definition = drillDown.users;

const title = computed(() => (props.person ? definition.nameOf(props.person) : definition.group));
const back = computed(() => ({
    href: changeQuery(`/environments/${page.props.environment.uuid}/users`, { period: props.period.value }),
    label: 'All users',
}));

const lists = [
    { ...definition.lists.table, prop: 'table', page: 'page' },
    { ...definition.lists.exceptions, prop: 'exceptions', page: 'exceptions_page' },
].map((list) => ({ ...list, linked: list.columns.filter(({ leadsTo }) => leadsTo) }));
const hrefOf = (column, row) => eventHref(column, row, page.props.environment.uuid, props.period.value);

// Two events can be equal in every column, so each is known by its place on the page.
const rowsOf = ({ rows }) => rows.map((row, id) => ({ id, ...row }));
</script>

<template>
    <!-- Without the exceptions the page is as unavailable as without the requests. -->
    <AppEventPage
        :title="title"
        :noun="definition.noun"
        :source="definition.source"
        :figures="definition.figureCount"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="exceptions && table"
        :back="back"
        :addition="person ? definition.additionOf(person) : null"
        :also-ask="['person', 'exceptions']"
    >
        <AppFigureCard
            :title="definition.chartTitle(period.value)"
            :figures="definition.figures(summary)"
            :chart="chart"
            :width="period.width"
            :series="definition.series"
        />
        <AppTable
            v-for="list in lists"
            :key="list.prop"
            :columns="list.columns"
            :rows="rowsOf(props[list.prop])"
            row-key="id"
            :empty="list.empty"
            :query="query"
            :paging="props[list.prop]"
            :noun="list.lines"
            :list="{ prop: list.prop, page: list.page }"
        >
            <template #heading>
                <div class="flex h-11 items-center justify-between border-b border-line px-4">
                    <h2 class="text-sm font-semibold">All {{ list.lines[1] }}</h2>
                    <p class="text-xs text-ink-muted" aria-live="polite">{{ formatLength(props[list.prop], list.lines) }}</p>
                </div>
            </template>
            <template v-for="column in list.linked" :key="column.key" #[column.key]="{ row }">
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

        <template v-if="person === null" #empty>
            <section class="flex h-140 flex-col items-center justify-center gap-4 rounded-lg border border-line bg-surface text-center">
                <h2 class="text-lg font-semibold">Nothing is stored for this user</h2>
                <p class="w-130 text-[13px] text-ink-muted">
                    Their events may be older than Laradar keeps them, or the address belongs to another environment.
                </p>
            </section>
        </template>
    </AppEventPage>
</template>
