<template>
    <Layout title="Queries">
        <template #actions>
            <ReportingPeriod />
        </template>
        <div class="space-y-3">
            <Card :columns="2" header="Query Information" inner-class="p-0">
                <template #column-1>
                    <div class="flex flex-col gap-2">
                        <div class="pt-3 px-4 flex flex-col gap-1">
                            <span class="font-mono tracking-tight leading-tight text-gray-500 font-light uppercase text-xs">Calls</span>
                            <span class="font-mono">{{ summaryData.total_count }}</span>
                        </div>
                        <QueriesCallsBarChart
                            :loading="chartsLoading"
                            :chart-data="barChartData"
                        />
                    </div>
                </template>
                <template #column-2>
                    <div class="flex flex-col gap-2">
                        <div class="flex flex-row justify-between">
                            <div class="pt-3 px-4 flex flex-col gap-1">
                                <span class="font-mono tracking-tight leading-tight text-gray-500 font-light uppercase text-xs">Duration</span>
                                <span class="font-mono">{{ formatDuration(summaryData.sum_duration ?? 0) }}</span>
                            </div>
                            <div class="pt-3 px-4 flex flex-col gap-1 text-right">
                                <span class="font-mono tracking-tight leading-tight text-gray-500 font-light uppercase text-xs">Avg</span>
                                <span class="font-mono">{{ formatDuration(parseInt(summaryData.avg_duration ?? '0')) }}</span>
                            </div>
                        </div>

                        <QueriesDurationLineChart
                            :loading="chartsLoading"
                            :chart-data="lineChartData"
                        />
                    </div>
                </template>
            </Card>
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
import Layout from "@/Layouts/Web/Layout.vue";
import Card from "@/Components/Card.vue";
import {Cog, Eye, Plus} from "lucide-vue-next";
import GenericTable from "@/Components/GenericTable.vue";
import {Link, usePage} from "@inertiajs/vue3";
import Button from "@/Components/Form/Button.vue";
import ReportingPeriod from "@/Components/Analytics/ReportingPeriod.vue";
import InfoItem from "@/Components/InfoItem.vue";
import QueriesCallsBarChart from "@/Components/Analytics/QueriesCallsBarChart.vue";
import QueriesDurationLineChart from "@/Components/Analytics/QueriesDurationLineChart.vue";
import { useFormatter } from '@/Composables/useFormatter.js';

export default {
    name: "Index",
    components: {
        QueriesDurationLineChart, useFormatter,
        QueriesCallsBarChart,
        InfoItem, ReportingPeriod, Plus, Button, Link, Cog, GenericTable, Eye, Card, Layout},
    props: {
        queries: Object,
    },
    data() {
        return {
            summaryData: {
                total_count: 0
            },
            barChartData: {
                dates: [],
                counts: [],
                series: []
            },
            lineChartData: {
                dates: [],
                minimum: [],
                maximum: [],
                average: [],
            },
            chartsLoading: true,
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
    mounted() {
        this.fetchData();
    },
    methods: {
        formatDuration(duration) {
            const {formatDuration} = useFormatter();
            return formatDuration(duration);
        },
        async fetchData() {
            this.chartsLoading = true;
            let response = await axios.get(`/environment/${this.environment.id}/queries/test`);

            this.summaryData = response.data.summary;

            this.barChartData.dates = response.data.time_series.map(item => item.datetime);
            this.lineChartData.dates = response.data.time_series.map(item => item.datetime);

            this.barChartData.counts = response.data.time_series.map(item => item.count);
            this.lineChartData.average = response.data.time_series.map(item => item.avg_duration);
            this.lineChartData.minimum = response.data.time_series.map(item => item.min_duration);
            this.lineChartData.maximum = response.data.time_series.map(item => item.max_duration);

            this.chartsLoading = false;
            console.log(response);
            console.log(this.barChartData);
        }
    },
    computed: {
        environment() {
            return usePage().props.currentEnvironment;
        }
    }
}
</script>
