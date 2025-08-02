<template>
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
</template>

<script>
import {useFormatter} from "@/Composables/useFormatter.js";
import Card from "@/Components/Card.vue";
import QueriesDurationLineChart from "@/Components/Analytics/QueryEvents/QueriesDurationLineChart.vue";
import QueriesCallsBarChart from "@/Components/Analytics/QueryEvents/QueriesCallsBarChart.vue";

export default {
    components: {QueriesCallsBarChart, Card, QueriesDurationLineChart},
    props: {
        environment: Object,
        identifier: {
            type: String,
            default: null,
        }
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
            let identifier = this.identifier ?? '';
            let response = await axios.get(`/environment/${this.environment.id}/queries/analytics/${identifier}`);

            this.summaryData = response.data.summary;

            this.barChartData.dates = response.data.time_series.map(item => item.datetime);
            this.lineChartData.dates = response.data.time_series.map(item => item.datetime);

            this.barChartData.counts = response.data.time_series.map(item => item.count);
            this.lineChartData.average = response.data.time_series.map(item => item.avg_duration);
            this.lineChartData.minimum = response.data.time_series.map(item => item.min_duration);
            this.lineChartData.maximum = response.data.time_series.map(item => item.max_duration);

            this.chartsLoading = false;
        }
    },
}
</script>
