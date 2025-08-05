<template>
    <Layout title="Cache">
        <template #actions>
            <div class="flex items-center justify-between gap-3">
                <TimezoneSelector />
                <ReportingPeriod />
            </div>
        </template>
        <div class="space-y-3">
            <EventsCharts
                :analytics-url="`/environment/${environment.id}/cache/analytics`"
                :chart-types="['bar', 'bar']"
                :series="[['hit_count', 'miss_count', ['delete_count', 'write_count']], ['write_count', 'delete_count']]"
                :series-titles="[['Hits', 'Misses', 'Others'], ['Writes', 'Deletes']]"
                :series-types="[['number', 'number', 'number'], ['number', 'number']]"
                :sub-headers="[['hit_count', 'miss_count', ['write_count', 'delete_count']], ['write_count', 'delete_count']]"
                :sub-header-titles="[['Hits', 'Misses', 'Others'], ['Writes', 'Deletes']]"
                :sub-header-types="[['number', 'number', 'number'], ['number', 'number']]"
                :colors="[['rgb(16, 185, 129)', 'rgb(220, 53, 69)', 'rgb(174,174,174)'], ['rgb(25,58,224)', 'rgb(232,149,71)']]"
                :header-titles="['Events', 'Failures']"
                :header-values="['total_count', ['delete_count', 'write_count']]"
                :header-types="['number', 'number']"
            />
            <div class="flex flex-row justify-end pr-1">
                <DataSearch
                    placeholder="Search keys"
                    :only="['caches']"
                />
            </div>
            <Card inner-class="p-0 text-xs" :header="caches.data.total + ' keys'">
                <GenericTable
                    :columns="columns"
                    :rows="caches.data"
                    :pagination="caches.data"
                    prop-name="caches"
                    :sort="caches.sort"
                >
                    <template #cell-percent="{row}">
                        {{ calculatePercentage(row) }}
                    </template>
                    <template #empty>No keys found</template>
                </GenericTable>
            </Card>
        </div>
    </Layout>
</template>

<script>
import {Eye} from "lucide-vue-next";
import Layout from "@/Layouts/Web/Layout.vue";
import ReportingPeriod from "@/Components/Analytics/ReportingPeriod.vue";
import Card from "@/Components/Card.vue";
import GenericTable from "@/Components/GenericTable.vue";
import {Link, usePage} from "@inertiajs/vue3";
import TimezoneSelector from "@/Components/Analytics/TimezoneSelector.vue";
import EventsCharts from "@/Components/Analytics/Events/EventsCharts.vue";
import DataSearch from "@/Components/Analytics/Events/DataSearch.vue";

export default {
    name: "CacheEventIndex",
    components: {
        DataSearch,
        EventsCharts,
        TimezoneSelector, Link, GenericTable, Card, ReportingPeriod, Layout, Eye},
    props: {
        caches: Object,
    },
    data() {
        return {
            columns: [
                { key: 'key', label: 'Key', class: "w-[25%] xl:w-[30%] 2xl:w-[35%] truncate", sortable: true },
                { key: 'percent', label: 'Hit %', class: 'text-right' },
                { key: 'hits', label: 'Hits', class: 'text-right', type: 'number', sortable: true },
                { key: 'misses', label: 'Misses', class: 'text-right', type: 'number', sortable: true },
                { key: 'writes', label: 'Writes', class: 'text-right', type: 'number', sortable: true },
                { key: 'deletes', label: 'Deletes', class: 'text-right', type: 'number', sortable: true },
                { key: 'failures', label: 'Failures', class: 'text-right', type: 'number', sortable: true },
                { key: 'total_count', label: 'Total', class: 'text-right', type: 'number', sortable: true },
            ]
        }
    },
    methods: {
        calculatePercentage(row) {
            let total = parseInt(row.total_count ?? '0');
            let hits = parseInt(row.hits ?? '0');
            let misses = parseInt(row.misses ?? '0');
            let totalAttempts = hits + misses;

            if (hits === 0)
            {
                return "0%";
            }

            if (total === 0) {
                return "N/A";
            }

            if (misses === 0) {
                return "100%";
            }

            let percent = (hits / totalAttempts) * 100;
            return percent.toFixed(0) + "%";
        },
    },
    computed: {
        environment() {
            return usePage().props.currentEnvironment;
        }
    }
}
</script>
