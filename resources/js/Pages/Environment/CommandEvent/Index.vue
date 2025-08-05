<template>
    <Layout title="Commands">
        <template #actions>
            <div class="flex items-center justify-between gap-3">
                <TimezoneSelector />
                <ReportingPeriod />
            </div>
        </template>
        <div class="space-y-3">
            <EventsCharts
                :analytics-url="`/environment/${environment.id}/commands/analytics`"
                :chart-types="['bar', 'line']"
                :series="[['success_count', 'failed_count'], ['avg_duration']]"
                :series-titles="[['Successful', 'Unsuccessful'], ['Average']]"
                :series-types="[['number', 'number'], ['duration']]"
                :sub-headers="[['success_count', 'failed_count'], ['avg_duration']]"
                :sub-header-titles="[['Successful', 'Unsuccessful'], ['Avg']]"
                :sub-header-types="[['number', 'number', 'number'], ['duration']]"
                :colors="[['rgb(16, 185, 129)', 'rgb(220, 53, 69)'], ['rgb(16, 185, 129)']]"
                :header-titles="['Executions', 'Duration']"
                :header-values="['total_count', 'sum_duration']"
                :header-types="['number', 'duration']"
            />
            <div class="flex flex-row justify-end pr-1">
                <DataSearch
                    placeholder="Search commands"
                    :only="['commands']"
                />
            </div>
            <Card inner-class="p-0 text-xs" :header="commands.data.total + ' commands'">
                <GenericTable
                    :columns="columns"
                    :rows="commands.data"
                    :pagination="commands.data"
                    prop-name="commands"
                    :sort="commands.sort"
                    :link="(row) => `/environment/${environment.id}/commands/${row.identifier}`"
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
        commands: Object,
    },
    data() {
        return {
            columns: [
                { key: 'name', label: 'Command', class: "truncate", sortable: true },
                { key: 'success_count', label: 'Success', class: 'text-right w-26', type: 'number', sortable: true },
                { key: 'failed_count', label: 'Failed', class: 'text-right w-26', type: 'number', sortable: true },
                { key: 'total_count', label: 'Total', class: 'text-right w-26', type: 'number', sortable: true },
                { key: 'avg_duration', label: 'Avg', class: 'text-right w-32 hidden 2xl:table-cell', type: 'microseconds', sortable: true },
                { key: 'max_duration', label: 'Max', class: 'text-right w-32 hidden xl:table-cell', type: 'microseconds', sortable: true },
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
