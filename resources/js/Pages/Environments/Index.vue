<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import AppFiguresError from '@/Components/AppFiguresError.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppSparkline from '@/Components/AppSparkline.vue';
import AppSummaryStrip from '@/Components/AppSummaryStrip.vue';
import AppTable from '@/Components/AppTable.vue';
import { formatChange } from '@/composables/comparePeriods.js';
import { formatCount, formatHeadline, formatNumberOf } from '@/composables/formatCount.js';
import { describeReceiving, receivingDots } from '@/composables/receiving.js';
import { useDelayed } from '@/composables/useDelayed.js';
import { useKept } from '@/composables/useKept.js';

const props = defineProps({
    // where a new environment goes
    team: { type: Object, required: true },
    // of every team of the user, each with the name of its `team`
    environments: { type: Array, required: true },
    retention_days: { type: Number, required: true },
    // { this_month, last_month, last_month_so_far, last_event_at, days } by UUID. They arrive after the page, and are null
    // when ClickHouse is unavailable.
    figures: { type: [Object, null], default: undefined },
});

const page = usePage();
const hasSeveralTeams = computed(() => page.props.switcher.teams.length > 1);
const { kept, shown, hasFailed } = useKept(props, ['figures']);
const isDimmed = useDelayed(() => kept.value !== null);
const hasNoFigures = computed(() => props.figures === null || (props.figures === undefined && hasFailed.value));

const rows = computed(() => {
    if (!shown.value.figures) {
        return props.environments;
    }

    return props.environments
        // One that was deleted since the page was opened has none.
        .filter(({ uuid }) => shown.value.figures[uuid])
        .map((environment) => {
            const ofThis = shown.value.figures[environment.uuid];

            return {
                ...environment,
                ...ofThis,
                receiving: describeReceiving(ofThis.last_event_at),
                change: formatChange(ofThis.this_month, ofThis.last_month_so_far),
            };
        })
        .sort((a, b) => b.this_month - a.this_month);
});

const count = { align: 'right', class: 'w-[142px]', format: formatHeadline };
const names = { key: 'name', label: 'Environment' };
const columns = computed(() =>
    hasNoFigures.value
        ? [names]
        : [
              names,
              { key: 'receiving', label: 'Last event', class: 'w-[182px]' },
              { key: 'this_month', label: 'This month', ...count, cell: 'font-medium' },
              { key: 'last_month', label: 'Last month', ...count, cell: 'text-ink-secondary' },
              { key: 'change', label: 'Change', align: 'right', class: 'w-[112px]', cell: 'text-xs text-ink-muted' },
              { key: 'days', label: 'Last 30 days', align: 'right', class: 'w-[226px]' },
          ],
);

const sum = (key) => (shown.value.figures ? formatHeadline(rows.value.reduce((total, row) => total + row[key], 0)) : undefined);

// Days and months are counted in UTC.
const today = new Date();
const monthOf = (time) => new Intl.DateTimeFormat('en-GB', { month: 'long', timeZone: 'UTC' }).format(time);
const lastMonth = new Date(Date.UTC(today.getUTCFullYear(), today.getUTCMonth() - 1));

const receiving = computed(() => {
    if (!shown.value.figures || rows.value.length === 0) {
        return null;
    }

    const count = rows.value.filter((row) => row.receiving.state === 'receiving').length;
    const quiet = rows.value.length - count;

    return `${formatCount(count)} receiving events${quiet === 0 ? '' : `, ${formatCount(quiet)} quiet`}`;
});

const strip = computed(() => [
    {
        label: 'Events this month',
        value: sum('this_month'),
        note: `${today.getUTCDate() === 1 ? '1' : `1 to ${today.getUTCDate()}`} ${monthOf(today)}`,
    },
    { label: 'Events last month', value: sum('last_month'), note: `All of ${monthOf(lastMonth)}` },
    { label: 'Environments', value: formatCount(rows.value.length), note: receiving.value },
    {
        label: 'Events are kept for',
        value: formatNumberOf(props.retention_days, ['day', 'days']),
        note: "Set in the server's configuration",
    },
]);

// The time of each point of a line, from 29 days ago until today.
const dayOf = new Intl.DateTimeFormat('en-GB', { day: 'numeric', month: 'short', timeZone: 'UTC' });
const spansOf = (days) =>
    days.map((_, index) => {
        const age = days.length - 1 - index;

        return age === 0 ? 'Today so far' : `${dayOf.format(today.getTime() - age * 86_400_000)} (UTC)`;
    });

function describeDays(days) {
    const total = days.reduce((sum, events) => sum + events, 0);

    return `${formatNumberOf(total, ['event', 'events'])} in the last 30 days, at most ${formatCount(Math.max(...days))} in one day`;
}
</script>

<template>
    <AppPageHeader title="Environments" :subtitle="hasSeveralTeams ? 'All of your teams' : team.name">
        <AppButton :href="`/teams/${team.id}/environments/create`" :icon="Plus">New environment</AppButton>
    </AppPageHeader>

    <AppFiguresError v-if="figures === null" title="Event data is unavailable" :only="['figures']" is-low>
        Laradar cannot reach its event storage, so there are no figures to show. Your apps are not affected: new events are
        still being accepted and are held on disk until storage is back.
    </AppFiguresError>
    <AppFiguresError v-else-if="hasNoFigures" title="Event data could not be loaded" :only="['figures']" is-low>
        The request for these figures failed. Check your connection, then try again. If it keeps failing, the log of the
        Laradar server says why.
    </AppFiguresError>
    <AppSummaryStrip v-else :class="{ 'is-old': isDimmed }" :figures="strip" />

    <AppTable
        :class="{ 'is-old': isDimmed }"
        :columns="columns"
        :rows="rows"
        row-key="uuid"
        row-class="h-[57px]"
        empty="No environments yet."
    >
        <template #name="{ row }">
            <span class="flex flex-col gap-0.5 leading-tight">
                <span class="flex items-center gap-3">
                    <!-- The link covers the whole row. -->
                    <Link :href="`/environments/${row.uuid}/overview`" class="text-sm font-semibold after:absolute after:inset-0">
                        {{ row.name }}
                    </Link>
                    <AppBadge>{{ row.classification }}</AppBadge>
                </span>
                <span v-if="hasSeveralTeams" class="text-xs text-ink-muted">{{ row.team }}</span>
            </span>
        </template>
        <!-- Empty while the figures load, which the strip above says. Without an element the table would format a missing number. -->
        <template v-for="{ key } in shown.figures ? [] : columns.slice(1)" #[key] :key="key"><span /></template>
        <template v-if="shown.figures" #receiving="{ row }">
            <span class="flex items-center gap-2">
                <span class="size-1.5 rounded-full" :class="receivingDots[row.receiving.state]" aria-hidden="true" />
                <span :class="{ 'text-ink-secondary': row.receiving.state === 'receiving' }">{{ row.receiving.text }}</span>
            </span>
        </template>
        <template v-if="shown.figures" #days="{ row }">
            <span class="flex justify-end"><AppSparkline :values="row.days" :spans="spansOf(row.days)" :label="describeDays(row.days)" /></span>
        </template>
    </AppTable>
</template>
