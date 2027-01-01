<script setup>
import { computed, nextTick, onScopeDispose, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, ChevronRight } from '@lucide/vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppTable from '@/Components/AppTable.vue';
import AppSelect from '@/Components/Form/AppSelect.vue';
import { executionHref, executionName, shortExecutionName } from '@/composables/execution.js';
import { formatExactTime } from '@/composables/formatTime.js';
import { classOfLevel } from '@/composables/logLevels.js';
import { periods as names } from '@/composables/periods.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    query: { type: Object, required: true },
    // those that the lines can be narrowed to
    levels: { type: Array, required: true },
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    table: { type: [Object, null], default: undefined },
});

const page = usePage();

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

// The choice shows at once, before the lines arrive.
const level = ref(props.query.level ?? '');

const showAnswered = () => (level.value = props.query.level ?? '');

watch(() => props.query, showAnswered);

// A visit that fails changes nothing, so the choice goes back to what the lines are. It may be a later one that took the
// choice along. The figures load in visits of their own, which are asynchronous.
const stopListening = router.on('finish', async ({ detail: { visit } }) => {
    if (!visit.async && !visit.interrupted) {
        await nextTick();
        showAnswered();
    }
});
onScopeDispose(stopListening);

function choose(value, filter) {
    level.value = value;
    filter({ level: value || null });
}

const empty = computed(() => {
    if (!props.query.level) {
        return 'No line matches this search.';
    }

    return props.query.search === '' ? 'No line of this level in this period.' : 'No line of this level matches this search.';
});

const dotOf = (level) => (level.toLowerCase() === 'debug' ? 'bg-ink-faint' : dots[classOfLevel(level)]);

const capitalise = (text) => text.charAt(0).toUpperCase() + text.slice(1);

const choices = computed(() => [{ value: '', label: 'All levels' }, ...props.levels.map((value) => ({ value, label: capitalise(value) }))]);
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
        <AppFigureCard
            :title="`Log lines by level per ${names[period.value].unit}`"
            :chart="chart"
            :width="period.width"
            :series="series"
        />
        <AppTable
            :columns="columns"
            :rows="rows"
            row-key="id"
            :empty="empty"
            row-class="h-[41px]"
            :is-open="(id) => open.has(id)"
            :query="query"
            :paging="table"
            :noun="['line', 'lines']"
            search-label="Search messages"
        >
            <template #filter="{ filter }">
                <div class="w-36">
                    <AppSelect
                        :model-value="level"
                        label="Level"
                        hide-label
                        :options="choices"
                        @update:model-value="(value) => choose(value, filter)"
                    />
                </div>
            </template>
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
                <span class="block truncate font-mono text-xs text-ink-muted" :title="executionName(row.execution_type, row.execution_name)">
                    {{ shortExecutionName(row.execution_type, row.execution_name) }}
                </span>
            </template>
            <template #detail="{ row }">
                <div class="flex flex-col gap-1.5 pr-5 pb-4 pl-13 text-xs leading-[1.2]">
                    <h3 class="font-medium text-ink-secondary">Written during</h3>
                    <p class="mb-2 font-mono break-words">
                        <Link
                            v-if="row.execution"
                            :href="executionHref(page.props.environment.uuid, row.execution, period.value)"
                            class="text-accent-ink hover:underline"
                            >{{ executionName(row.execution_type, row.execution_name) }}</Link
                        >
                        <template v-else>{{ executionName(row.execution_type, row.execution_name) }}</template>
                    </p>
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
