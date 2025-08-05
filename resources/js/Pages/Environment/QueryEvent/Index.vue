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
            <div class="flex flex-row justify-end pr-1">
                <DataSearch
                    placeholder="Search queries"
                    :only="['queries']"
                />
            </div>
            <Card inner-class="p-0 text-xs" :header="queries.data.total + ' queries'">
                <GenericTable
                    :columns="columns"
                    :rows="queries.data"
                    :pagination="queries.data"
                    :sort="queries.sort"
                    prop-name="queries"
                    :link="(row) => `/environment/${environment.id}/queries/${row.identifier}`"
                >
                    <template #empty>No queries found</template>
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
import DataSearch from "@/Components/Analytics/Events/DataSearch.vue";

export default {
    name: "Index",
    components: {
        DataSearch,
        EventsCharts,
        TimezoneSelector, Link, GenericTable, Card, Layout, ReportingPeriod, Eye},
    props: {
        queries: Object,
    },
    data() {
        return {
            columns: [
                { key: 'sql', label: 'SQL', class: "text-xs truncate", expand: true, sortable: true },
                { key: 'connection', label: 'Connection', class: 'w-34 whitespace-nowrap text-right hidden lg:table-cell', sortable: true },
                { key: 'count', label: 'Calls', class: 'w-24 whitespace-nowrap text-right ', type: 'number', sortable: true },
                { key: 'total_duration', label: 'Total', class: 'w-28 whitespace-nowrap text-right hidden xl:table-cell', type: 'microseconds', sortable: true },
                { key: 'avg_duration', label: 'Avg', class: 'w-28 whitespace-nowrap text-right', type: 'microseconds', sortable: true },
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
