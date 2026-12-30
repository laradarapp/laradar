<script setup>
import { computed, ref, watch } from 'vue';
import { ChevronDown, ChevronRight } from '@lucide/vue';
import AppEventChart from '@/Components/AppEventChart.vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppTable from '@/Components/AppTable.vue';
import { formatExactTime } from '@/composables/formatTime.js';
import { classOfLevel } from '@/composables/logLevels.js';
import { periods as names } from '@/composables/periods.js';
import { shortClassName } from '@/composables/shortClassName.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    query: { type: Object, required: true },
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    table: { type: [Object, null], default: undefined },
});

const series = [
    { key: 'info', label: 'Info and debug', colour: '--chart-bar' },
    { key: 'warning', label: 'Warning', colour: '--warning' },
    { key: 'error', label: 'Error', colour: '--error' },
];

const columns = [
    { key: 'toggle', label: '', class: 'w-[46px]' },
    { key: 'time', label: 'Time', class: 'w-[162px]', sortable: true },
    { key: 'level', label: 'Level', class: 'w-[92px]' },
    { key: 'message', label: 'Message' },
    { key: 'execution_name', label: 'Written during', class: 'w-[266px]' },
];

const dots = { error: 'bg-error', warning: 'bg-warning', info: 'bg-ink-muted' };

// A line has no id, and two can be equal in every field, so it is known by its place on the page.
const rows = computed(() => props.table.rows.map((row, id) => ({ id, ...row })));
const open = ref(new Set());

watch(
    () => props.table,
    () => open.value.clear(),
);

function toggle(id) {
    if (!open.value.delete(id)) {
        open.value.add(id);
    }
}

const dotOf = (level) => (level.toLowerCase() === 'debug' ? 'bg-ink-faint' : dots[classOfLevel(level)]);

const capitalise = (text) => text.charAt(0).toUpperCase() + text.slice(1);

/** A request is named by its method and path. Other executions also need their kind, such as "Scheduled task". */
function executionName({ execution_type: type, execution_name: name }) {
    return type === 'request' && name !== '' ? name : `${capitalise(type.replaceAll('_', ' '))} ${name}`.trim();
}

/** The same with the class of a job alone. The whole name is in the tooltip. */
function shortExecutionName(row) {
    return executionName(row.execution_type === 'job' ? { ...row, execution_name: shortClassName(row.execution_name) } : row);
}
</script>

<template>
    <AppEventPage
        title="Logs"
        noun="log lines"
        source="Log"
        :figures="0"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
    >
        <AppEventChart
            :title="`Log lines by level per ${names[period.value].unit}`"
            :chart="chart"
            :width="period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="rows"
            row-key="id"
            empty="No line matches this search."
            row-class="h-[41px]"
            :is-open="(id) => open.has(id)"
            :query="query"
            :paging="table"
            :noun="['line', 'lines']"
            search-label="Search messages"
        >
            <template #toggle="{ row }">
                <button
                    type="button"
                    class="flex size-5 items-center justify-center text-ink-muted hover:text-ink"
                    :aria-expanded="open.has(row.id)"
                    :aria-label="`Context of ${row.message}`"
                    @click="toggle(row.id)"
                >
                    <component
                        :is="open.has(row.id) ? ChevronDown : ChevronRight"
                        class="size-[13px]"
                        :stroke-width="1.8"
                        aria-hidden="true"
                    />
                </button>
            </template>
            <template #time="{ row }">
                <time :datetime="row.time" class="font-mono text-xs whitespace-nowrap text-ink-muted">
                    {{ formatExactTime(new Date(row.time)) }}
                </time>
            </template>
            <template #level="{ row }">
                <span
                    class="flex items-center gap-2 text-xs font-medium"
                    :class="classOfLevel(row.level) === 'info' ? 'text-ink-muted' : 'text-ink'"
                >
                    <span class="size-1.5 shrink-0 rounded-full" :class="dotOf(row.level)" aria-hidden="true" />
                    <span class="truncate">{{ capitalise(row.level) }}</span>
                </span>
            </template>
            <template #message="{ row }">
                <span :class="open.has(row.id) ? 'break-words whitespace-pre-wrap' : 'block truncate'" :title="row.message">{{
                    row.message
                }}</span>
            </template>
            <template #execution_name="{ row }">
                <span class="block truncate font-mono text-xs text-ink-muted" :title="executionName(row)">
                    {{ shortExecutionName(row) }}
                </span>
            </template>
            <template #detail="{ row }">
                <div class="flex flex-col gap-1.5 pr-5 pb-4 pl-13 text-xs leading-[1.2]">
                    <h3 class="font-medium text-ink-secondary">Context</h3>
                    <p v-if="row.context === null" class="text-ink-muted">This context cannot be read.</p>
                    <p v-else-if="row.context.length === 0" class="text-ink-muted">This line has no context.</p>
                    <dl v-else class="flex flex-col gap-1.5 font-mono">
                        <div v-for="({ key, value }, index) in row.context" :key="index" class="flex gap-3">
                            <dt class="w-37.5 shrink-0 break-words text-ink-muted">{{ key }}</dt>
                            <dd class="min-w-0 break-words whitespace-pre-wrap">{{ value }}</dd>
                        </div>
                    </dl>
                </div>
            </template>
        </AppTable>
    </AppEventPage>
</template>
