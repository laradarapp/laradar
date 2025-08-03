<template>
    <Layout title="Outgoing Requests">
        <template #actions>
            <div class="flex items-center justify-between gap-3">
                <TimezoneSelector />
                <ReportingPeriod />
            </div>
        </template>
        <div class="space-y-3">
            <EventsCharts
                :analytics-url="`/environment/${environment.id}/outgoing-requests/analytics`"
                :chart-types="['bar', 'line']"
                :series="[['2xx_count', '4xx_count', '5xx_count'], ['avg_duration', 'max_duration']]"
                :series-titles="[['1/2/3xx', '4xx', '5xx'], ['Average', 'Max']]"
                :series-types="[['number', 'number', 'number'], ['duration', 'duration']]"
                :sub-headers="[['2xx_count', '4xx_count', '5xx_count'], ['avg_duration']]"
                :sub-header-titles="[['1/2/3xx', '4xx', '5xx'], ['Avg']]"
                :sub-header-types="[['number', 'number', 'number'], ['duration']]"
                :colors="[['rgb(16, 185, 129)', 'rgb(232,149,71)', 'rgb(220, 53, 69)'], ['rgb(16, 185, 129)', 'rgb(220, 53, 69)']]"
                :header-titles="['Requests', 'Duration']"
                :header-values="['total_count', 'sum_duration']"
                :header-types="['number', 'duration']"
            />
        </div>
    </Layout>
</template>

<script>
import Layout from "@/Layouts/Web/Layout.vue";
import ReportingPeriod from "@/Components/Analytics/ReportingPeriod.vue";
import TimezoneSelector from "@/Components/Analytics/TimezoneSelector.vue";
import GenericTable from "@/Components/GenericTable.vue";
import {Eye} from "lucide-vue-next";
import Card from "@/Components/Card.vue";
import {usePage} from "@inertiajs/vue3";
import EventsCharts from "@/Components/Analytics/Events/EventsCharts.vue";

export default {
    name: "Index",
    components: {EventsCharts, Card, Eye, GenericTable, TimezoneSelector, ReportingPeriod, Layout},
    computed: {
        environment() {
            return usePage().props.currentEnvironment;
        }
    }
}
</script>
