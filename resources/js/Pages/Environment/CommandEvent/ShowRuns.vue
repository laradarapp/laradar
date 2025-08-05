<template>
    <Layout title="Command Executions" back="Commands" :back-path="`/environment/${environment.id}/commands`">
        <template #actions>
            <div class="flex items-center justify-between gap-3">
                <TimezoneSelector />
                <ReportingPeriod />
            </div>
        </template>
        <div class="space-y-3">
            <EventsCharts
                :analytics-url="`/environment/${environment.id}/commands/analytics/${identifier}`"
                :chart-types="['bar', 'line']"
                :series="[['success_count', 'failed_count'], ['avg_duration']]"
                :series-titles="[['Successful', 'Unsuccessful'], ['Average']]"
                :series-types="[['number', 'number'], ['duration']]"
                :sub-headers="[['success_count', 'failed_count'], ['avg_duration']]"
                :sub-header-titles="[['Successful', 'Unsuccessful'], ['Avg']]"
                :sub-header-types="[['number', 'number', 'number'], ['duration']]"
                :colors="[['rgb(16, 185, 129)', 'rgb(220, 53, 69)'], ['rgb(16, 185, 129)']]"
                :header-titles="['Calls', 'Duration']"
                :header-values="['total_count', 'sum_duration']"
                :header-types="['number', 'duration']"
            />
            <div class="flex flex-row justify-end pr-1">
                <DataFilters
                    :options="['all', 'success', 'failure', '>avg']"
                    default-value="all"
                    :only="['commandRuns']"
                />
            </div>
            <Card inner-class="p-0 text-xs" :header="commandRuns.data.total + ' command executions'">
                <GenericTable
                    :columns="columns"
                    :rows="commandRuns.data"
                    :pagination="commandRuns.data"
                    prop-name="commandRuns"
                    :sort="commandRuns.sort"
                >
                    <template #empty>No executions found</template>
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
    name: 'ShowRuns',
    components: {DataFilters, Link, Eye, TimezoneSelector, Card, ReportingPeriod, Layout, GenericTable, EventsCharts},
    props: {
        commandRuns: Object,
        identifier: String,
    },
    data() {
        return {
            columns: [
                { key: 'date', label: 'Date', class: "w-50 font-mono text-xs", type: "datetime", sortable: true },
                { key: 'command', label: 'Command', class: "truncate font-mono", sortable: true },
                { key: 'exit_code', label: 'Exit Code', class: "w-42 text-right", sortable: true },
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
