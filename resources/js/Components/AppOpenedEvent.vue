<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppOpenedError from '@/Components/AppOpenedError.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { drillDown, formatStatus, toneOfStatus } from '@/composables/drillDown.js';
import { eventRanBy, lineKinds } from '@/composables/execution.js';
import { formatDuration } from '@/composables/formatDuration.js';
import { periods as names } from '@/composables/periods.js';
import { useDelayed } from '@/composables/useDelayed.js';

const props = defineProps({
    // the line of the timeline, which this is shown below: a query or an outgoing request
    row: { type: Object, required: true },
    // { id, event, summary } of the open row. The event is null if it is not stored, and the summary of its group if it is
    // unavailable. undefined while it loads, null when ClickHouse is unavailable
    opened: { type: [Object, null], default: undefined },
    // whether the request for it ended without it
    hasFailed: { type: Boolean, default: false },
    // whether it was there before, and is being asked for again
    isOld: { type: Boolean, default: false },
    // that of the summary, such as "24H"
    period: { type: String, required: true },
});

defineEmits(['retry']);

const page = usePage();
const isDimmed = useDelayed(() => props.isOld);
const isQuery = computed(() => props.row.kind === 'query');
const noun = computed(() => (isQuery.value ? 'query' : 'outgoing request'));
const path = computed(() => lineKinds[props.row.kind].path);
const definition = computed(() => drillDown[path.value]);
const event = computed(() => props.opened?.event);
const isLoading = computed(() => props.opened === undefined && !props.hasFailed);
// What the line has of the statement or host. It shows until the whole is there, so that this opens at about its final height.
const beginning = computed(() => props.row.label + (props.row.is_label_cut ? '…' : ''));
const summary = computed(() => props.opened?.summary);
const ranBy = computed(() => eventRanBy(event.value));
const over = computed(() => `the last ${names[props.period].name}`);
const href = computed(() =>
    changeQuery(`/environments/${page.props.environment.uuid}/${path.value}/${props.row.group}`, { period: props.period }),
);
</script>

<template>
    <div class="border-t border-line bg-page text-xs" :class="{ 'is-old': isDimmed }" :inert="isOld">
        <div v-if="event || isLoading" class="flex flex-col gap-4 p-4">
            <!-- All of it can be reached with the keyboard too. -->
            <pre
                v-if="isQuery"
                class="max-h-[420px] overflow-y-auto rounded-lg border border-line bg-surface p-4 font-mono leading-relaxed break-words whitespace-pre-wrap"
                tabindex="0"
                role="region"
                aria-label="Statement"
                >{{ event ? event.sql : beginning }}</pre
            >
            <template v-if="event">
                <dl class="flex gap-10">
                    <div v-if="!isQuery" class="min-w-0">
                        <dt class="text-ink-muted">Host</dt>
                        <dd class="mt-1 font-mono break-all">{{ event.host }}</dd>
                    </div>
                    <div v-if="!isQuery" class="shrink-0">
                        <dt class="text-ink-muted">Status</dt>
                        <dd class="mt-1">
                            <AppBadge :tone="toneOfStatus(event.status)">{{ formatStatus(event.status) }}</AppBadge>
                        </dd>
                    </div>
                    <div class="shrink-0">
                        <dt class="text-ink-muted">Duration</dt>
                        <dd class="mt-1">{{ formatDuration(event.duration) }}</dd>
                    </div>
                    <div class="shrink-0">
                        <dt class="text-ink-muted">After</dt>
                        <dd class="mt-1">{{ formatDuration(row.offset) }}</dd>
                    </div>
                    <div v-if="isQuery" class="shrink-0">
                        <dt class="text-ink-muted">Connection</dt>
                        <dd class="mt-1">{{ event.connection || '–' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-ink-muted">Ran by</dt>
                        <dd class="mt-1 truncate" :title="ranBy.title">{{ ranBy.text }}</dd>
                    </div>
                </dl>
                <section>
                    <div class="mb-2.5 flex justify-between gap-4">
                        <h3 class="font-semibold">This {{ isQuery ? 'query' : 'host' }} over {{ over }}</h3>
                        <Link :href="href" class="font-semibold text-accent-ink hover:underline">All {{ definition.noun }}</Link>
                    </div>
                    <div v-if="summary === null" class="flex items-center gap-4">
                        <p class="text-ink-muted">These figures are unavailable, because Laradar cannot reach its event storage.</p>
                        <AppButton variant="secondary" size="small" @click="$emit('retry')">Try again</AppButton>
                    </div>
                    <!-- The execution can be older than the period. An average of nothing would read as very fast. -->
                    <p v-else-if="summary.events === 0" class="text-ink-muted">No {{ definition.noun }} in {{ over }}.</p>
                    <AppSummaryStrip v-else :figures="definition.figures(summary, period, true)" is-fitted />
                </section>
            </template>
            <!-- What is known of this run, and the figures. -->
            <template v-else>
                <div class="flex gap-10">
                    <dl v-if="!isQuery" class="min-w-0">
                        <dt class="text-ink-muted">Host</dt>
                        <dd class="mt-1 font-mono break-all">{{ beginning }}</dd>
                    </dl>
                    <span v-for="fact in 4" :key="fact" class="flex h-9 shrink-0 flex-col justify-between py-0.5 motion-safe:animate-pulse">
                        <span class="h-3 w-14 rounded bg-skeleton" />
                        <span class="h-3 w-20 rounded bg-skeleton" />
                    </span>
                </div>
                <div class="flex flex-col gap-2.5 motion-safe:animate-pulse" role="status">
                    <span class="sr-only">Loading</span>
                    <span class="flex h-4 items-center justify-between">
                        <span class="h-3 w-48 rounded bg-skeleton" />
                        <span class="h-3 w-28 rounded bg-skeleton" />
                    </span>
                    <span class="flex h-[104px] divide-x divide-line rounded-lg border border-line bg-surface">
                        <span v-for="figure in isQuery ? 4 : 5" :key="figure" class="flex flex-1 flex-col gap-3 p-4">
                            <span class="h-3 w-16 rounded bg-skeleton" />
                            <span class="h-4 w-20 rounded bg-skeleton" />
                            <span class="h-3 w-24 rounded bg-skeleton" />
                        </span>
                    </span>
                </div>
            </template>
        </div>
        <p v-else-if="opened" class="p-4 text-ink-muted">This {{ noun }} is not stored any more.</p>
        <AppOpenedError v-else :noun="noun" :has-failed="hasFailed" @retry="$emit('retry')" />
    </div>
</template>
