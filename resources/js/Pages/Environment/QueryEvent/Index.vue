<template>
    <Layout title="Queries">
        <template #actions>
            <div class="flex items-center justify-between gap-3">
                <TimezoneSelector />
                <ReportingPeriod />
            </div>
        </template>
        <div class="space-y-3">
            <EventsCharts
                :analytics-url="`/environment/${environment.id}/queries/analytics`"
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
            <Card inner-class="p-0 text-xs" :header="queries.data.total + ' queries'">
                <GenericTable
                    :columns="columns"
                    :rows="queries.data"
                    :pagination="queries.data"
                    :sort="queries.sort"
                    prop-name="queries"
                >
                    <template #cell-actions="{row}">
                        <div class="flex justify-end gap-2">
                            <Link :href="'/environment/' + environment.id + '/queries/' + row.identifier" class="py-2 px-3 border border-gray-300 rounded-md inline-flex items-center" >
                                <Eye class="text-gray-600 h-4 w-4" />
                            </Link>
                        </div>
                    </template>
                    <template #empty>
                        <div class="text-center py-4 text-base">
                            <p>No queries found</p>
                        </div>
                    </template>
                </GenericTable>
            </Card>
        </div>
    </Layout>
</template>

<script>


import ReportingPeriod from "@/Components/Analytics/ReportingPeriod.vue";
import Layout from "@/Layouts/Web/Layout.vue";
import Card from "@/Components/Card.vue";
import GenericTable from "@/Components/GenericTable.vue";
import {Link, usePage} from "@inertiajs/vue3";
import {Eye} from "lucide-vue-next"
import TimezoneSelector from "@/Components/Analytics/TimezoneSelector.vue";
import EventsCharts from "@/Components/Analytics/Events/EventsCharts.vue";

export default {
    name: "Index",
    components: {
        EventsCharts,
        TimezoneSelector, Link, GenericTable, Card, Layout, ReportingPeriod, Eye},
    props: {
        queries: Object,
    },
    data() {
        return {
            columns: [
                { key: 'sql', label: 'SQL', class: "truncate", expand: true, sortable: true },
                { key: 'connection', label: 'Connection', class: 'w-34 whitespace-nowrap text-right hidden lg:table-cell', sortable: true },
                { key: 'count', label: 'Calls', class: 'w-24 whitespace-nowrap text-right ', type: 'number', sortable: true },
                { key: 'total_duration', label: 'Total', class: 'w-28 whitespace-nowrap text-right hidden xl:table-cell', type: 'microseconds', sortable: true },
                { key: 'avg_duration', label: 'Avg', class: 'w-28 whitespace-nowrap text-right', type: 'microseconds', sortable: true },
                { key: 'actions', class: 'whitespace-nowrap w-24', label: ''}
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
