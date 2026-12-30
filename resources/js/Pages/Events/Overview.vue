<script setup>
import { computed } from 'vue';
import AppEventChart from '@/Components/AppEventChart.vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppOverviewCard from '@/Components/AppOverviewCard.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { comparePeriods } from '@/composables/comparePeriods.js';
import { formatCount, formatHeadline, formatNumberOf } from '@/composables/formatCount.js';
import { formatDuration } from '@/composables/formatDuration.js';
import { formatShare } from '@/composables/formatPercent.js';
import { formatAgo } from '@/composables/formatTime.js';
import { responseSeries } from '@/composables/responses.js';
import { shortClassName } from '@/composables/shortClassName.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    environment: { type: Object, required: true },
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    summary: { type: [Object, null], default: undefined },
    chart: { type: [Object, null], default: undefined },
    // { exceptions, jobs }: the first rows of each page
    table: { type: [Object, null], default: undefined },
});

const figures = computed(() => {
    const { requests, exceptions, jobs } = props.summary;

    return [
        {
            label: 'Requests',
            value: formatHeadline(requests.events),
            note: comparePeriods(requests.events, requests.previous, props.period.value),
        },
        {
            label: 'Server errors',
            value: formatHeadline(requests.server_errors),
            note: `${formatShare(requests.server_errors, requests.events)} of requests`,
            tone: requests.server_errors > 0 ? 'error' : undefined,
        },
        // Without requests nothing was measured.
        requests.events === 0
            ? { label: 'Average duration', value: '–', note: 'p95 –' }
            : { label: 'Average duration', value: formatDuration(requests.average), note: `p95 ${formatDuration(requests.p95)}` },
        {
            label: 'Exceptions',
            value: formatHeadline(exceptions.events),
            note: `${formatNumberOf(exceptions.groups, ['group', 'groups'])}, ${formatCount(exceptions.unhandled_groups)} unhandled`,
            tone: exceptions.events > 0 ? 'warning' : undefined,
        },
        {
            label: 'Failed jobs',
            value: formatHeadline(jobs.failed),
            note: `of ${formatNumberOf(jobs.attempts, ['attempt', 'attempts'])}`,
            tone: jobs.failed > 0 ? 'error' : undefined,
        },
    ];
});

const line = { key: 'p95', label: 'p95 duration', colour: '--accent' };

// From the left of a job's bar to its right.
const outcomes = [
    { key: 'failed', colour: 'bg-error' },
    { key: 'released', colour: 'bg-warning' },
    { key: 'processed', colour: 'bg-ok' },
];

const outcomesOf = (job) => outcomes.filter(({ key }) => job[key] > 0);

/** Says in words what the bar of a job shows. */
const describeOutcomes = (job) =>
    outcomesOf(job)
        .map(({ key }) => `${formatCount(job[key])} ${key}`)
        .join(', ') || 'Never tried';

const linkTo = (path, text) => ({
    text,
    href: changeQuery(`/environments/${props.environment.uuid}/${path}`, { period: props.period.value }),
});

const exceptionsLink = computed(() => {
    const { groups } = props.summary.exceptions;

    return groups === 0 ? null : linkTo('exceptions', `All ${formatNumberOf(groups, ['group', 'groups'])}`);
});
</script>

<template>
    <AppEventPage
        title="Overview"
        noun="requests, exceptions or jobs"
        source="Overview"
        :period="period"
        :periods="periods"
        :summary="summary"
        :chart="chart"
        :table="table"
    >
        <AppSummaryStrip :figures="figures" />
        <AppEventChart
            title="Requests and p95 duration"
            :chart="chart"
            :width="period.width"
            :series="responseSeries"
            :line="line"
        />
        <div class="flex items-start gap-4">
            <AppOverviewCard
                v-slot="{ row }"
                title="Exceptions"
                :link="exceptionsLink"
                :rows="table.exceptions"
                empty="No exceptions in this period."
            >
                <div class="min-w-0 flex-1 text-xs leading-[1.2]">
                    <p class="truncate font-mono font-medium" :title="row.exception">{{ shortClassName(row.exception) }}</p>
                    <p class="mt-0.5 truncate text-ink-muted" :title="row.message">{{ row.message }}</p>
                </div>
                <span class="min-w-13 text-right font-medium tabular-nums">
                    {{ formatCount(row.total) }}<span class="sr-only"> exceptions,</span>
                </span>
                <span class="w-[78px] text-right text-xs text-ink-faint">{{ formatAgo(new Date(row.last_seen)) }}</span>
            </AppOverviewCard>
            <AppOverviewCard
                v-slot="{ row }"
                title="Jobs"
                :link="linkTo('jobs', 'All jobs')"
                :rows="table.jobs"
                empty="No jobs in this period."
            >
                <!-- One class may run on several queues, so the queue stays visible beside a long name. All that follows has a
                     fixed width, with room for a count of seven digits, so that the rows line up. -->
                <span class="flex min-w-0 flex-1 items-baseline gap-2 text-xs" :title="`${row.job}, queue ${row.queue}`">
                    <span class="truncate font-mono">{{ shortClassName(row.job) }}</span>
                    <span class="max-w-1/2 shrink-0 truncate text-ink-faint"><span class="sr-only">queue </span>{{ row.queue }}</span>
                </span>
                <!-- Each part is visible however small its share is. -->
                <span class="flex h-1.5 w-30 shrink-0 overflow-hidden rounded-[3px] bg-sunken" role="img" :aria-label="describeOutcomes(row)">
                    <span
                        v-for="{ key, colour } in outcomesOf(row)"
                        :key="key"
                        class="min-w-0.5 basis-0"
                        :class="colour"
                        :style="{ flexGrow: row[key] }"
                    />
                </span>
                <span class="w-[66px] shrink-0 text-right tabular-nums">{{ formatCount(row.total) }}<span class="sr-only"> attempts,</span></span>
                <span
                    class="w-[66px] shrink-0 text-right tabular-nums"
                    :class="row.failed > 0 ? 'font-medium text-error' : 'text-ink-faint'"
                >
                    {{ formatCount(row.failed) }}<span class="sr-only"> failed, average</span>
                </span>
                <span class="w-[54px] shrink-0 text-right text-xs whitespace-nowrap text-ink-muted">
                    {{ row.average === null ? '–' : formatDuration(row.average) }}
                </span>
            </AppOverviewCard>
        </div>
    </AppEventPage>
</template>
