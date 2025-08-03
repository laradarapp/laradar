<template>
    <Layout title="Query Event" back="Queries" :back-path="`/environment/${environment.id}/queries`">
        <template #actions>
            <div class="flex items-center justify-between gap-3">
                <TimezoneSelector />
                <ReportingPeriod />
            </div>
        </template>
        <div class="space-y-3">
            <EventsCharts
                :analytics-url="`/environment/${environment.id}/queries/analytics/${queryInfo.identifier}`"
                :chart-types="['bar', 'line']"
                :series="[['count'], ['avg_duration', 'max_duration']]"
                :series-titles="[['Count'], ['Average', 'Max']]"
                :series-types="[['number'], ['duration', 'duration']]"
                :sub-headers="[[], ['avg_duration', 'max_duration']]"
                :sub-header-titles="[[], ['Avg', 'Max']]"
                :sub-header-types="[[], ['duration', 'duration']]"
                :colors="[['rgb(16, 185, 129)'], ['rgb(16, 185, 129)', 'rgb(220, 53, 69)']]"
                :header-titles="['Calls', 'Duration']"
                :header-values="['total_count', 'sum_duration']"
                :header-types="['number', 'duration']"
            />
            <Card :columns="2" header="Query Information">
                <template #column-1>
                    <div class="flex flex-col gap-4 font-mono">
                        <InfoItem
                            title="Total Time"
                            class="text-sm"
                            title-class="uppercase"
                            :information="formatMicroseconds(queryInfo.total_duration)"
                        />
                        <InfoItem
                            title="Avg Time"
                            class="text-sm"
                            title-class="uppercase"
                            :information="avg_duration"
                        />
                        <InfoItem
                            title="Min Time"
                            class="text-sm"
                            title-class="uppercase"
                            :information="min_duration"
                        />
                        <InfoItem
                            title="Max Time"
                            class="text-sm"
                            title-class="uppercase"
                            :information="max_duration"
                        />
                        <InfoItem
                            title="Calls"
                            class="text-sm"
                            title-class="uppercase"
                            :information="queryInfo.count.toString()"
                        />
                        <InfoItem
                            title="Connection"
                            class="text-sm"
                            title-class="uppercase"
                            :information="queryInfo.connection"
                        />
                    </div>
                </template>
                <template #column-2>
                    <div class="text-sm font-mono">{{ queryInfo.sql }}</div>
                </template>
            </Card>
        </div>
    </Layout>
</template>

<script>
import Layout from "@/Layouts/Web/Layout.vue";
import Card from "@/Components/Card.vue";
import InfoItem from "@/Components/InfoItem.vue";
import ReportingPeriod from "@/Components/Analytics/ReportingPeriod.vue";
import {usePage} from "@inertiajs/vue3";
import TimezoneSelector from "@/Components/Analytics/TimezoneSelector.vue";
import EventsCharts from "@/Components/Analytics/Events/EventsCharts.vue";

export default {
    name: 'Show',
    components: {EventsCharts, TimezoneSelector, ReportingPeriod, InfoItem, Card, Layout},
    props: {
        queryInfo: Object,
    },
    methods: {
        formatMicroseconds(microseconds) {
            let value, unit;

            if (microseconds < 1000) {
                value = microseconds;
                unit = 'μs';
            } else if (microseconds < 1000000) {
                value = microseconds / 1000;
                unit = 'ms';
            } else if (microseconds < 60000000) {
                value = microseconds / 1000000;
                unit = 's';
            } else {
                value = microseconds / 60000000;
                unit = 'm';
            }

            const formatted = value.toFixed(2).replace(/\.?0+$/, '');
            return `${formatted}${unit}`;
        },
    },
    computed: {
        environment() {
            return usePage().props.currentEnvironment;
        },
        avg_duration() {
            return this.queryInfo.avg_duration
                ? this.formatMicroseconds(this.queryInfo.avg_duration)
                : 'N/A';
        },
        min_duration() {
            return this.queryInfo.min_duration
                ? this.formatMicroseconds(this.queryInfo.min_duration)
                : 'N/A';
        },
        max_duration() {
            return this.queryInfo.max_duration
                ? this.formatMicroseconds(this.queryInfo.max_duration)
                : 'N/A';
        }
    }
}
</script>
