<template>
    <Card :columns="2" inner-class="p-0">
        <template #column-1>
            <div class="flex flex-col gap-2">
                <div class="flex flex-row justify-between">
                    <div class="pt-3 px-4 flex flex-col gap-1">
                        <span class="font-mono tracking-tight leading-tight text-gray-500 font-light uppercase text-xs">Events</span>
                        <span class="font-mono">{{ summaryData.total_count }}</span>
                    </div>
                    <div class="flex flex-row gap-1">
                        <div class="pt-3 px-4 flex flex-col gap-1 text-right">
                            <div class="flex items-center justify-end gap-1">
                                <div class="h-2.5 w-1 rounded-md" style="background-color: rgb(16, 185, 129)"></div>
                                <span class="font-mono tracking-tight leading-tighter text-gray-500 font-light uppercase text-xs">Hits</span>
                            </div>
                            <span class="font-mono">{{ summaryData.hit_count }}</span>
                        </div>
                        <div class="pt-3 px-4 flex flex-col gap-1 text-right">
                            <div class="flex items-center justify-end gap-1">
                                <div class="h-2.5 w-1 rounded-md" style="background-color: rgb(220, 53, 69)"></div>
                                <span class="font-mono tracking-tight leading-tighter text-gray-500 font-light uppercase text-xs">Misses</span>
                            </div>
                            <span class="font-mono">{{ summaryData.miss_count }}</span>
                        </div>
                        <div class="pt-3 px-4 flex flex-col gap-1 text-right">
                            <div class="flex items-center justify-end gap-1">
                                <div class="h-2.5 w-1 rounded-md" style="background-color: rgb(174, 174, 174)"></div>
                                <span class="font-mono tracking-tight leading-tighter text-gray-500 font-light uppercase text-xs">Others</span>
                            </div>
                            <span class="font-mono">{{ failureCount }}</span>
                        </div>
                    </div>
                </div>

                <CacheEventsBarChart
                    :loading="chartsLoading"
                    :chart-data="barChartData"
                />
            </div>
        </template>
        <template #column-2>
            <div class="flex flex-col gap-2">
                <div class="flex flex-row justify-between">
                    <div class="pt-3 px-4 flex flex-col gap-1">
                        <span class="font-mono tracking-tight leading-tight text-gray-500 font-light uppercase text-xs">Failures</span>
                        <span class="font-mono">{{ failureCount }}</span>
                    </div>
                    <div class="flex flex-row gap-1">
                        <div class="pt-3 px-4 flex flex-col gap-1 text-right">
                            <div class="flex items-center justify-end gap-1">
                                <div class="h-2.5 w-1 rounded-md" style="background-color: rgb(25, 58, 224)"></div>
                                <span class="font-mono tracking-tight leading-tighter text-gray-500 font-light uppercase text-xs">Writes</span>
                            </div>
                            <span class="font-mono">{{ summaryData.write_count }}</span>
                        </div>
                        <div class="pt-3 px-4 flex flex-col gap-1 text-right">
                            <div class="flex items-center justify-end gap-1">
                                <div class="h-2.5 w-1 rounded-md" style="background-color: rgb(152, 152, 152)"></div>
                                <span class="font-mono tracking-tight leading-tighter text-gray-500 font-light uppercase text-xs">Deletes</span>
                            </div>
                            <span class="font-mono">{{ summaryData.delete_count }}</span>
                        </div>
                    </div>
                </div>

                <CacheEventsBarChartFailures
                    :loading="chartsLoading"
                    :chart-data="barChartData"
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
import CacheEventsBarChart from "@/Components/Analytics/CacheEvents/CacheEventsBarChart.vue";
import CacheEventsBarChartFailures from "@/Components/Analytics/CacheEvents/CacheEventsBarChartFailures.vue";

export default {
    name: "CacheEventCharts",
    components: {CacheEventsBarChartFailures, CacheEventsBarChart, QueriesCallsBarChart, Card, QueriesDurationLineChart},
    props: {
        environment: Object,
    },
    data() {
        return {
            summaryData: {
                total_count: 0
            },
            barChartData: {
                dates: [],
                hits: [],
                misses: [],
                others: [],
                deletes: [],
                writes: [],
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
            let response = await axios.get(`/environment/${this.environment.id}/cache/analytics`);

            this.summaryData = response.data.summary;

            this.barChartData.dates = response.data.time_series.map(item => item.datetime);
            //this.lineChartData.dates = response.data.time_series.map(item => item.datetime);

            this.barChartData.hits = response.data.time_series.map(item => item.hit_count);
            this.barChartData.misses = response.data.time_series.map(item => item.miss_count);
            this.barChartData.deletes = response.data.time_series.map(item => item.delete_count);
            this.barChartData.writes = response.data.time_series.map(item => item.write_count);
            this.barChartData.others = response.data.time_series.map(item =>
                parseInt(item.delete_count ?? '0') + parseInt(item.write_count ?? '0')
            );



            //this.lineChartData.average = response.data.time_series.map(item => item.avg_duration);
            //this.lineChartData.minimum = response.data.time_series.map(item => item.min_duration);
            //this.lineChartData.maximum = response.data.time_series.map(item => item.max_duration);

            this.chartsLoading = false;
        }
    },
    computed: {
        failureCount() {
            const writes = parseInt(this.summaryData?.write_count ?? '0');
            const deletes = parseInt(this.summaryData?.delete_count ?? '0');
            return writes + deletes;
        }
    },
}
</script>
