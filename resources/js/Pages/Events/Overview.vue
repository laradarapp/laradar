<script setup>
import { computed } from 'vue';
import AppEventPage from '@/Components/AppEventPage.vue';
import AppFigureCard from '@/Components/AppFigureCard.vue';
import AppOverviewCard from '@/Components/AppOverviewCard.vue';
import { changeQuery } from '@/composables/changeQuery.js';
import { comparePeriods } from '@/composables/comparePeriods.js';
import { formatCount, formatHeadline, formatNumberOf } from '@/composables/formatCount.js';
import { formatDuration } from '@/composables/formatDuration.js';
import { formatShare } from '@/composables/formatPercent.js';
import { formatAgo } from '@/composables/formatTime.js';
import { periods as names } from '@/composables/periods.js';
import { responseSeries } from '@/composables/responses.js';
import { shortClassName } from '@/composables/shortClassName.js';
import { useKept } from '@/composables/useKept.js';

defineOptions({ inheritAttrs: false });

const props = defineProps({
    environment: { type: Object, required: true },
    period: { type: Object, required: true },
    periods: { type: Array, required: true },
    summary: { type: [Object, null], default: undefined },
    // { requests, exceptions, jobs }: the chart of each page
    chart: { type: [Object, null], default: undefined },
    // { exceptions, jobs }: the first rows of each page
    table: { type: [Object, null], default: undefined },
});

const { kept, shown } = useKept(props);

const linkTo = (path, text) => ({
    text,
    href: changeQuery(`/environments/${props.environment.uuid}/${path}`, { period: shown.value.period.value }),
});

/** What is wrong in the period, such as "3 failed jobs", with the way to it. */
const alertOf = (count, noun, path) =>
    count === 0 ? null : { ...linkTo(path, `${formatNumberOf(count, noun)} over the last ${names[shown.value.period.value].name}`), noun: path };

const activity = computed(() => {
    const { events, previous, success, client_errors: clientErrors, server_errors: serverErrors, average, p95 } = shown.value.summary.requests;
    const share = (count) => `${formatShare(count, events)} of requests`;

    return {
        figures: [
            { label: 'Requests', value: formatHeadline(events), note: comparePeriods(events, previous, shown.value.period.value) },
            { label: '1/2/3xx', value: formatHeadline(success), note: share(success) },
            {
                label: '4xx',
                value: formatHeadline(clientErrors),
                note: share(clientErrors),
                tone: clientErrors > 0 ? 'warning' : undefined,
            },
            {
                label: '5xx',
                value: formatHeadline(serverErrors),
                note: share(serverErrors),
                tone: serverErrors > 0 ? 'error' : undefined,
            },
            // Without requests nothing was measured.
            events === 0
                ? { label: 'Average duration', value: '–', note: 'p95 –' }
                : { label: 'Average duration', value: formatDuration(average), note: `p95 ${formatDuration(p95)}` },
        ],
        alert: alertOf(serverErrors, ['server error', 'server errors'], 'requests'),
    };
});

const exceptionFigures = computed(() => {
    const { events, groups, unhandled, unhandled_groups: unhandledGroups, users } = shown.value.summary.exceptions;

    return [
        { label: 'Occurrences', value: formatHeadline(events) },
        { label: 'Groups', value: formatHeadline(groups), note: `${formatCount(unhandledGroups)} unhandled` },
        { label: 'Unhandled', value: formatHeadline(unhandled), tone: unhandled > 0 ? 'error' : undefined },
        { label: 'Users affected', value: formatHeadline(users) },
    ];
});

const jobs = computed(() => {
    const { attempts, processed, released, failed } = shown.value.summary.jobs;
    const share = (count) => `${formatShare(count, attempts)} of attempts`;

    return {
        figures: [
            { label: 'Attempts', value: formatHeadline(attempts) },
            { label: 'Processed', value: formatHeadline(processed), note: share(processed) },
            {
                label: 'Released',
                value: formatHeadline(released),
                note: share(released),
                tone: released > 0 ? 'warning' : undefined,
            },
            { label: 'Failed', value: formatHeadline(failed), note: share(failed), tone: failed > 0 ? 'error' : undefined },
        ],
        alert: alertOf(failed, ['failed job', 'failed jobs'], 'jobs'),
    };
});

// Grey, because a second blue could not be told apart from the bars.
const line = { key: 'p95', label: 'p95 duration', colour: '--ink-muted' };

/** Handled and unhandled exceptions as one. */
const occurrences = computed(() => {
    const { starts, series } = shown.value.chart.exceptions;

    return { starts, series: { total: series.handled.map((handled, bar) => handled + series.unhandled[bar]) } };
});
const occurrenceSeries = [{ key: 'total', label: 'Occurrences', colour: '--error' }];

const jobSeries = [
    { key: 'processed', label: 'Processed', colour: '--chart-bar' },
    { key: 'released', label: 'Released', colour: '--warning' },
    { key: 'failed', label: 'Failed', colour: '--error' },
];

// From the left of a job's bar to its right.
const outcomes = [
    { key: 'failed', colour: 'bg-error' },
    { key: 'released', colour: 'bg-warning' },
    { key: 'processed', colour: 'bg-chart-bar' },
];

const outcomesOf = (job) => outcomes.filter(({ key }) => job[key] > 0);

/** Says in words what the bar of a job shows, such as "12 processed, 1 failed, 13 in all". */
function describeOutcomes(job) {
    const parts = outcomesOf(job).map(({ key }) => `${formatCount(job[key])} ${key}`);

    if (parts.length === 0) {
        return 'Never tried';
    }

    return [...parts.reverse(), ...(parts.length > 1 ? [`${formatCount(job.total)} in all`] : [])].join(', ');
}

const exceptionsLink = computed(() => {
    const { groups } = shown.value.summary.exceptions;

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
        :kept="kept"
    >
        <AppFigureCard
            title="Activity"
            :figures="activity.figures"
            :chart="shown.chart.requests"
            :width="shown.period.width"
            :series="responseSeries"
            :line="line"
            :alert="activity.alert"
        />
        <AppFigureCard
            title="Exceptions"
            :figures="exceptionFigures"
            :chart="occurrences"
            :width="shown.period.width"
            :series="occurrenceSeries"
        />
        <AppFigureCard
            title="Jobs"
            :figures="jobs.figures"
            :chart="shown.chart.jobs"
            :width="shown.period.width"
            :series="jobSeries"
            :alert="jobs.alert"
        />
        <div class="flex items-start gap-4">
            <AppOverviewCard
                v-slot="{ row }"
                title="Exceptions"
                :link="exceptionsLink"
                :rows="shown.table.exceptions"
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
                :rows="shown.table.jobs"
                empty="No jobs in this period."
            >
                <!-- One class may run on several queues, so the queue stands below the name. All that follows has a fixed width, with
                     room for a count of seven digits, so that the rows line up. -->
                <div class="min-w-0 flex-1 text-xs" :title="`${row.job}, queue ${row.queue}`">
                    <p class="truncate font-mono font-medium">{{ shortClassName(row.job) }}</p>
                    <p class="mt-0.5 truncate text-ink-muted"><span class="sr-only">queue </span>{{ row.queue }}</p>
                </div>
                <!-- Each part is visible however small its share is. -->
                <span
                    class="flex h-1.5 w-10 shrink-0 overflow-hidden rounded-[3px] bg-sunken"
                    role="img"
                    :aria-label="describeOutcomes(row)"
                    :title="describeOutcomes(row)"
                >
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
                    :class="row.failed > 0 ? 'font-medium text-error-ink' : 'text-ink-faint'"
                >
                    {{ formatCount(row.failed) }}<span class="sr-only"> failed, average</span>
                </span>
                <span class="w-[62px] shrink-0 text-right text-xs whitespace-nowrap text-ink-muted">
                    {{ row.average === null ? '–' : formatDuration(row.average) }}
                </span>
            </AppOverviewCard>
        </div>
    </AppEventPage>
</template>
