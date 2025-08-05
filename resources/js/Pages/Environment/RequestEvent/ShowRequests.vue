<template>
    <Layout title="Route Requests" back="Requests" :back-path="`/environment/${environment.id}/requests`">
        <template #actions>
            <div class="flex items-center justify-between gap-3">
                <TimezoneSelector />
                <ReportingPeriod />
            </div>
        </template>
        <div class="space-y-3">
            <EventsCharts
                :analytics-url="`/environment/${environment.id}/requests/analytics/${identifier}`"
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
                <DataFilters
                    :options="['all', '2xx', '4xx', '5xx', '>avg']"
                    default-value="all"
                    :only="['requests']"
                />
            </div>
            <Card inner-class="p-0 text-xs" :header="requests.data.total + ' requests'">
                <GenericTable
                    :columns="columns"
                    :rows="requests.data"
                    :pagination="requests.data"
                    prop-name="requests"
                    :sort="requests.sort"
                >
                    <template #empty>No requests found</template>
                    <template #cell-actions="{row}">
                        <div class="flex justify-end gap-2">
                            <Link :href="'/environment/' + environment.id + '/requests/' + row.identifier" class="py-2 px-3 border border-gray-300 rounded-md inline-flex items-center" >
                                <Eye class="text-gray-600 h-4 w-4" />
                            </Link>
                        </div>
                    </template>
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

export default {
    name: 'Index',
    components: {DataFilters, Link, Eye, TimezoneSelector, Card, ReportingPeriod, Layout, GenericTable, EventsCharts},
    props: {
        requests: Object,
        identifier: String,
    },
    data() {
        return {
            columns: [
                { key: 'date', label: 'Date', class: "w-50 font-mono text-xs", type: "datetime", sortable: true },
                { key: 'method', label: 'Method', class: "w-24 font-mono", sortable: true },
                { key: 'url', label: 'Details', class: "truncate", sortable: true, type: 'route' },
                { key: 'status_code', label: 'Status', class: "w-24 text-right", sortable: true },
                { key: 'duration', label: 'Duration', class: "w-32 text-right", type: "microseconds", sortable: true },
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
