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
            <div class="flex flex-row justify-end pr-1">
                <DataSearch
                    placeholder="Search hosts"
                    :only="['outgoing_requests']"
                />
            </div>
            <Card inner-class="p-0 text-xs" :header="outgoing_requests.data.total + ' hosts'">
                <GenericTable
                    :columns="columns"
                    :rows="outgoing_requests.data"
                    :pagination="outgoing_requests.data"
                    prop-name="outgoing_requests"
                    :sort="outgoing_requests.sort"
                >
                    <template #cell-actions="{row}">
                        <div class="flex justify-end gap-2">
                            <Link :href="'/environment/' + environment.id + '/outgoing-requests/' + row.identifier" class="py-2 px-3 border border-gray-300 rounded-md inline-flex items-center" >
                                <Eye class="text-gray-600 h-4 w-4" />
                            </Link>
                        </div>
                    </template>
                    <template #empty>No hosts found</template>
                </GenericTable>
            </Card>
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
import {Link, usePage} from "@inertiajs/vue3";
import EventsCharts from "@/Components/Analytics/Events/EventsCharts.vue";
import DataSearch from "@/Components/Analytics/Events/DataSearch.vue";

export default {
    name: "Index",
    components: {DataSearch, Link, EventsCharts, Card, Eye, GenericTable, TimezoneSelector, ReportingPeriod, Layout},
    props: {
        outgoing_requests: Object,
    },
    data() {
        return {
            columns: [
                { key: 'key', label: 'Host', class: "w-[25%] xl:w-[30%] 2xl:w-[35%] truncate", sortable: true },
                { key: 'twos', label: '1/2/3XX', class: 'text-right w-24', type: 'number', sortable: true },
                { key: 'fours', label: '4XX', class: 'text-right w-22', type: 'number', sortable: true },
                { key: 'fives', label: '5XX', class: 'text-right w-22', type: 'number', sortable: true },
                { key: 'total_count', label: 'Total', class: 'text-right w-22', type: 'number', sortable: true },
                { key: 'avg_duration', label: 'Avg', class: 'text-right w-28', type: 'microseconds', sortable: true },
                { key: 'max_duration', label: 'Max', class: 'text-right w-28', type: 'microseconds', sortable: true },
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
