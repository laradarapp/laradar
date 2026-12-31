<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppEventSkeleton from '@/Components/AppEventSkeleton.vue';
import AppFiguresError from '@/Components/AppFiguresError.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppStackTrace from '@/Components/AppStackTrace.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
import AppTable from '@/Components/AppTable.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import {
    describeAttempts,
    describeLine,
    executionFigures,
    executionTypes,
    lineDetail,
    lineKinds,
    lineLabel,
    placeLine,
} from '@/composables/execution.js';
import { formatCount, formatNumberOf } from '@/composables/formatCount.js';
import { formatDuration } from '@/composables/formatDuration.js';
import { useFiguresRequest } from '@/composables/useFiguresRequest.js';
import { useOpenRow } from '@/composables/useOpenRow.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    // of the pages that this one leads to, such as "24H"
    period: { type: String, required: true },
    // { open }: the exception whose stack trace is shown, or null
    query: { type: Object, required: true },
    // These two arrive after the page, together. Each is null when ClickHouse is unavailable. An execution without a type has
    // no record of its own.
    execution: { type: [Object, null], default: undefined },
    // { rows, total }
    timeline: { type: [Object, null], default: undefined },
    // { id, frames } of the open exception, if there is one
    opened: { type: [Object, null], default: undefined },
});

const page = usePage();
const { isOpen, opened: openedRow, hasFailed: hasOpenFailed, toggle, retry, alsoAsk } = useOpenRow(props);
const parts = computed(() => ['execution', 'timeline', ...alsoAsk.value]);
const hasFailed = useFiguresRequest('timeline', () => [props.execution, props.timeline].includes(undefined));

const state = computed(() => {
    const arrived = [props.execution, props.timeline];

    if (arrived.includes(null)) {
        return 'unavailable';
    }

    if (arrived.includes(undefined)) {
        return hasFailed.value ? 'failed' : 'loading';
    }

    return props.execution.type === null && props.timeline.rows.length === 0 ? 'unknown' : 'ready';
});

const type = computed(() => executionTypes[props.execution?.type]);
const hrefOf = (path) => changeQuery(`/environments/${page.props.environment.uuid}/${path}`, { period: props.period });
const back = computed(() =>
    type.value ? { href: hrefOf(`${type.value.path}/${props.execution.group}`), label: type.value.backLabel } : null,
);

const total = computed(() => props.execution.duration);
const rows = computed(() => props.timeline.rows.map((line, id) => ({ id, ...line, bar: placeLine(line, total.value) })));
const openLabel = ({ open, label }) => (open ? `Stack trace of ${label}` : null);
const count = computed(() =>
    props.timeline.total > rows.value.length
        ? `The first ${formatCount(rows.value.length)} of ${formatCount(props.timeline.total)}`
        : formatNumberOf(props.timeline.total, ['event', 'events']),
);

const columns = computed(() => [
    { key: 'offset', label: 'After', class: 'w-[100px]', cell: 'font-mono text-xs text-ink-muted', format: formatDuration },
    { key: 'kind', label: 'Kind', class: 'w-[138px]', cell: 'text-xs text-ink-secondary', format: (kind) => lineKinds[kind].word },
    { key: 'label', label: 'What' },
    // Without a duration there is nothing to be proportional to.
    ...(total.value ? [{ key: 'bar', label: 'When', class: 'w-[34%]' }] : []),
    {
        key: 'duration',
        label: 'Duration',
        align: 'right',
        class: 'w-[100px]',
        cell: 'text-xs text-ink-muted',
        format: (duration) => (duration === null ? '–' : formatDuration(duration)),
    },
]);

const barColour = (kind) => (kind === 'exception' ? 'bg-error' : 'bg-chart-bar');
</script>

<template>
    <AppPageHeader :title="execution?.name || 'Execution'" :back="back" />

    <AppFiguresError v-if="state === 'unavailable'" :only="parts" title="This execution is unavailable">
        Laradar cannot reach its event storage, so there is nothing to show for this page. Your apps are not affected: new events
        are still being accepted and are held on disk until storage is back.
    </AppFiguresError>
    <AppFiguresError v-else-if="state === 'failed'" :only="parts" title="This execution could not be loaded">
        The request for it failed. Check your connection, then try again. If it keeps failing, the log of the Laradar server says
        why.
    </AppFiguresError>
    <AppEventSkeleton v-else-if="state === 'loading'" :figures="0" />
    <section
        v-else-if="state === 'unknown'"
        class="flex h-140 flex-col items-center justify-center gap-4 rounded-lg border border-line bg-surface text-center"
    >
        <h2 class="text-lg font-semibold">Nothing is stored for this execution.</h2>
        <p class="w-130 text-[13px] text-ink-muted">
            It may still be running, its events may be older than Laradar keeps them, or it belongs to another environment.
        </p>
    </section>
    <template v-else>
        <AppSummaryStrip v-if="type" :figures="executionFigures(execution, hrefOf)" />
        <p v-else class="rounded-lg border border-line bg-surface px-4 py-3 text-[13px] text-ink-muted">
            The record of the execution itself is not here (yet). Times count from the first event below.
        </p>
        <AppTable
            class="[&_table]:table-fixed"
            :columns="columns"
            :rows="rows"
            row-key="id"
            row-class="h-9"
            :open-label="rows.some(openLabel) ? openLabel : null"
            :is-open="(id) => Boolean(rows[id].open) && isOpen(rows[id].open)"
            :empty="`Nothing else was recorded during this ${type?.noun}.`"
            @toggle="(id) => toggle(rows[id].open)"
        >
            <template #heading>
                <div class="flex h-11 items-center justify-between border-b border-line px-4">
                    <h2 class="text-sm font-semibold">Timeline</h2>
                    <p class="text-xs text-ink-muted">{{ count }}</p>
                </div>
            </template>
            <template #detail>
                <AppStackTrace :opened="openedRow" :has-failed="hasOpenFailed" @retry="retry" />
            </template>
            <template #label="{ row }">
                <span class="flex items-baseline gap-3" :class="{ 'pt-2': row.attempts }">
                    <component
                        :is="row.group ? Link : 'span'"
                        :href="row.group ? hrefOf(`${lineKinds[row.kind].path}/${row.group}`) : undefined"
                        class="truncate font-mono text-xs"
                        :class="{ 'text-accent-ink hover:underline': row.group }"
                        :title="lineLabel(row)"
                        >{{ lineLabel(row) }}</component
                    >
                    <span v-if="row.detail" class="max-w-1/2 shrink-0 truncate text-xs text-ink-muted" :title="lineDetail(row)">{{
                        lineDetail(row)
                    }}</span>
                </span>
                <!-- Only a queued job has any. -->
                <span v-if="row.attempts?.total === 0" class="mt-1 block pb-2 text-xs text-ink-muted" title="Looked for in the 30 days after it was queued">
                    No attempt recorded yet
                </span>
                <span v-else-if="row.attempts" class="mt-1 flex flex-wrap gap-x-2 pb-2 text-xs text-ink-muted">
                    Attempts:
                    <component
                        :is="attempt.id ? Link : 'span'"
                        v-for="(attempt, index) in describeAttempts(row.attempts)"
                        :key="index"
                        :href="attempt.id ? hrefOf(`executions/${attempt.id}`) : undefined"
                        :class="{ 'text-accent-ink hover:underline': attempt.id }"
                        :title="attempt.title"
                        >{{ attempt.text }}</component
                    >
                    <span v-if="row.attempts.total > row.attempts.rows.length">
                        and {{ formatCount(row.attempts.total - row.attempts.rows.length) }} more
                    </span>
                </span>
            </template>
            <template #bar="{ row }">
                <!-- As long as the execution. A bar or a dot at the end stays inside. -->
                <span class="relative block h-4" :title="describeLine(row)">
                    <span class="absolute inset-x-0 top-1/2 h-px bg-line" aria-hidden="true" />
                    <span
                        v-if="row.bar.width === null"
                        class="absolute top-[5px] size-1.5 rounded-full"
                        :class="barColour(row.kind)"
                        :style="{ left: `min(${row.bar.left}%, calc(100% - 6px))` }"
                        aria-hidden="true"
                    />
                    <span
                        v-else
                        class="absolute top-1 h-2 min-w-0.5 rounded-[2px]"
                        :class="barColour(row.kind)"
                        :style="{ left: `min(${row.bar.left}%, calc(100% - 2px))`, width: `${row.bar.width}%` }"
                        aria-hidden="true"
                    />
                </span>
            </template>
        </AppTable>
    </template>
</template>
