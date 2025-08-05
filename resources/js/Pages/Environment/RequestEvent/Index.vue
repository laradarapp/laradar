<template>
    <Layout title="Requests">
        <template #actions>
            <div class="flex items-center justify-between gap-3">
                <TimezoneSelector />
                <ReportingPeriod />
            </div>
        </template>
        <div class="space-y-3">
            <EventsCharts
                :analytics-url="`/environment/${environment.id}/requests/analytics`"
                :chart-types="['bar', 'line']"
                :series="[['2xx_count', '4xx_count', '5xx_count'], ['avg_duration', 'max_duration']]"
                :series-titles="[['1/2/3xx', '4xx', '5xx'], ['Average', 'Max']]"
                :series-types="[['number', 'number', 'number'], ['duration', 'duration']]"
                :sub-headers="[['2xx_count', '4xx_count', '5xx_count'], ['avg_duration', 'max_duration']]"
                :sub-header-titles="[['1/2/3xx', '4xx', '5xx'], ['Avg', 'Max']]"
                :sub-header-types="[['number', 'number', 'number'], ['duration', 'duration']]"
                :colors="[['rgb(16, 185, 129)', 'rgb(232,149,71)', 'rgb(220, 53, 69)'], ['rgb(16, 185, 129)', 'rgb(220, 53, 69)']]"
                :header-titles="['Requests', 'Duration']"
                :header-values="['total_count', 'sum_duration']"
                :header-types="['number', 'duration']"
            />
            <div class="flex flex-row justify-end pr-1">
                <DataSearch
                    placeholder="Search routes"
                    :only="['requests']"
                />
            </div>
            <Card inner-class="p-0 text-xs" :header="requests.data.total + ' routes'">
                <GenericTable
                    :columns="columns"
                    :rows="requests.data"
                    :pagination="requests.data"
                    prop-name="requests"
                    :sort="requests.sort"
                    :link="(row) => `/environment/${environment.id}/requests/${row.identifier}`"
                >
                    <template #empty>No routes found</template>
                </GenericTable>
            </Card>
        </div>
    </Layout>
</template>

<script>
import {Link, usePage} from "@inertiajs/vue3";
import EventsCharts from "@/Components/Analytics/Events/EventsCharts.vue";
import GenericTable from "@/Components/GenericTable.vue";
import Layout from "@/Layouts/Web/Layout.vue";
import ReportingPeriod from "@/Components/Analytics/ReportingPeriod.vue";
import Card from "@/Components/Card.vue";
import TimezoneSelector from "@/Components/Analytics/TimezoneSelector.vue";
import {Eye} from "lucide-vue-next";
import DataFilters from "@/Components/Analytics/Events/DataFilters.vue";
import DataSearch from "@/Components/Analytics/Events/DataSearch.vue";

export default {
    name: 'Index',
    components: {
        DataSearch,
        DataFilters, Link, Eye, TimezoneSelector, Card, ReportingPeriod, Layout, GenericTable, EventsCharts},
    props: {
        requests: Object,
    },
    data() {
        return {
            columns: [
                { key: 'method', label: 'Methods', class: "w-24 font-mono text-xs", sortable: true },
                { key: 'route', label: 'Route', class: "truncate", sortable: true },
                { key: 'twos', label: '1/2/3XX', class: 'text-right w-24', type: 'number', sortable: true },
                { key: 'fours', label: '4XX', class: 'text-right w-22', type: 'number', sortable: true },
                { key: 'fives', label: '5XX', class: 'text-right w-22', type: 'number', sortable: true },
                { key: 'total_count', label: 'Total', class: 'text-right w-22', type: 'number', sortable: true },
                { key: 'avg_duration', label: 'Avg', class: 'text-right w-28 hidden 2xl:table-cell', type: 'microseconds', sortable: true },
                { key: 'max_duration', label: 'Max', class: 'text-right w-28 hidden xl:table-cell', type: 'microseconds', sortable: true },
            ]
        }
    },
    computed: {
        environment() {
            return usePage().props.currentEnvironment;
        }
    }
}
</script>
