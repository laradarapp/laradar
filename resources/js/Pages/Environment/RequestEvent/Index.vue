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
                :sub-headers="[['2xx_count', '4xx_count', '5xx_count'], ['avg_duration']]"
                :sub-header-titles="[['1/2/3xx', '4xx', '5xx'], ['Avg']]"
                :sub-header-types="[['number', 'number', 'number'], ['duration']]"
                :colors="[['rgb(16, 185, 129)', 'rgb(232,149,71)', 'rgb(220, 53, 69)'], ['rgb(16, 185, 129)', 'rgb(220, 53, 69)']]"
                :header-titles="['Requests', 'Duration']"
                :header-values="['total_count', 'sum_duration']"
                :header-types="['number', 'duration']"
            />
            <Card inner-class="p-0 text-xs" :header="requests.data.total + ' routes'">
                <GenericTable
                    :columns="columns"
                    :rows="requests.data"
                    :pagination="requests.data"
                    prop-name="requests"
                    :sort="requests.sort"
                >
                    <template #empty>No routes found</template>
                    <template #cell-actions="{row}">
                        <div class="flex justify-end gap-2">
                            <Link :href="'/environment/' + environment.id + '/requests/' + row.identifier" class="py-1 px-3 border border-gray-300 rounded-md inline-flex items-center" >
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

export default {
    name: 'Index',
    components: {Link, Eye, TimezoneSelector, Card, ReportingPeriod, Layout, GenericTable, EventsCharts},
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
                { key: 'actions', label: '', class: 'whitespace-nowrap w-24' },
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
