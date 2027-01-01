<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppFiguresError from '@/Components/AppFiguresError.vue';
import AppLoading from '@/Components/AppLoading.vue';
import AppTable from '@/Components/AppTable.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { formatCount, formatNumberOf } from '@/composables/formatCount.js';
import { useDelayed } from '@/composables/useDelayed.js';

const props = defineProps({
    // one of those that workTables() in drillDown.js gives
    table: { type: Object, required: true },
    // { rows, total }, which arrives after the page. null when ClickHouse is unavailable
    work: { type: [Object, null], default: undefined },
    // whether the request for it ended without it
    hasFailed: { type: Boolean, default: false },
    // whether it is that of the period before, until the new one arrives
    isOld: { type: Boolean, default: false },
    // what it covers beside the group of the page
    note: { type: String, default: null },
    // of the pages that it leads to, such as "24H"
    period: { type: String, required: true },
});

const page = usePage();

const isDimmed = useDelayed(() => props.isOld);
const rows = computed(() => props.work.rows.map(props.table.rowOf));
const count = computed(() =>
    props.work.total > rows.value.length
        ? `${formatCount(rows.value.length)} of ${formatCount(props.work.total)}`
        : formatNumberOf(props.work.total, props.table.noun),
);

function hrefOf(row) {
    const path = props.table.leadsTo(row);

    return path && changeQuery(`/environments/${page.props.environment.uuid}/${path}`, { period: props.period });
}
</script>

<template>
    <AppFiguresError v-if="work === null" is-low :only="[table.prop]" :title="`${table.title}: unavailable`">
        Laradar cannot reach its event storage. New events are still being accepted and are held on disk until storage is back.
    </AppFiguresError>
    <AppFiguresError v-else-if="work === undefined && hasFailed" is-low :only="[table.prop]" :title="`${table.title}: not loaded`">
        The request for this table failed. If it keeps failing, the log of the Laradar server says why.
    </AppFiguresError>
    <div v-else-if="work === undefined" class="rounded-lg border border-line bg-surface">
        <h2 class="flex h-11 items-center px-4 text-sm font-semibold">{{ table.title }}</h2>
        <AppLoading class="h-33 border-t border-line" :label="`${table.title}: loading`" />
    </div>
    <AppTable
        v-else
        :class="{ 'is-old': isDimmed }"
        :inert="isOld"
        class="shrink-0"
        :columns="table.columns"
        :rows="rows"
        row-key="id"
        row-class="min-h-9"
        empty="Nothing recorded in this period. Events stored by an older laradar-beacon do not say what ran them."
    >
        <template #heading>
            <div class="flex min-h-11 items-center justify-between gap-4 border-b border-line px-4 py-2">
                <div>
                    <h2 class="text-sm font-semibold">{{ table.title }}</h2>
                    <p v-if="note" class="text-xs text-ink-muted">{{ note }}</p>
                </div>
                <p v-if="rows.length > 0" class="shrink-0 text-xs text-ink-muted">{{ count }}</p>
            </div>
        </template>
        <template #name="{ row }">
            <Link v-if="hrefOf(row)" :href="hrefOf(row)" class="block truncate text-accent-ink hover:underline" :title="row.title">{{
                row.name
            }}</Link>
            <span v-else class="block truncate" :class="{ 'text-ink-muted': row.type === null }" :title="row.title">{{ row.name }}</span>
        </template>
    </AppTable>
</template>
