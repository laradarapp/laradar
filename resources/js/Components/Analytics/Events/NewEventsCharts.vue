<template>
    <Card :columns="chartCount" inner-class="p-0" :loading="loading" loading-class="min-h-[286px] flex flex-col" :header="title">
        <template #loading>
            <div class="flex-1 flex items-center justify-center">
                <Loader2 class="animate-spin text-primary size-18" />
            </div>
        </template>
        <template v-for="n in chartCount" :key="n" #[`column-${n}`]>
            <div class="flex flex-col gap-2" v-if="!loading && error == null && chartConfig[n - 1]['type'] === 'chart'">
                <div class="flex flex-row justify-between">
                    <div class="pt-3 px-4 flex flex-col gap-1">
                        <span class="font-mono tracking-tight leading-tight text-gray-500 font-light uppercase text-xs">{{ chartConfig[n - 1]['headerTitle'] }}</span>
                        <span class="font-mono">{{ loading || error != null ? "0" : getHeaderValue(chartConfig[n - 1]['headerValue'], chartConfig[n - 1]['headerType']) }}</span>
                    </div>
                    <div class="flex flex-row gap-1">
                        <div class="pt-3 px-4 flex flex-col gap-1 text-right" v-for="(header, index) in chartConfig[n - 1]['subHeaders']">
                            <div class="flex items-center justify-end gap-1">
                                <div class="h-2.5 w-1 rounded-md" :style="`background-color: ${chartConfig[n - 1]['colors'][index]}`"></div>
                                <span class="font-mono tracking-tight leading-tighter text-gray-500 font-light uppercase text-xs">{{ chartConfig[n - 1]['subHeaderTitles'][index] }}</span>
                            </div>
                            <span class="font-mono">{{ loading || error != null ? "0" : getHeaderValue(header, chartConfig[n - 1]['subHeaderTypes'][index]) }}</span>
                        </div>
                    </div>
                </div>
                <div class="w-full h-full min-h-[220px] relative overflow-hidden">
                    <div v-if="loading && error == null" class="absolute inset-0 flex items-center justify-center">
                        <div class="text-gray-500">Loading chart data...</div>
                    </div>

                    <div v-else-if="error" class="absolute inset-0 flex items-center justify-center">
                        <div class="text-red-500">{{ error }}</div>
                    </div>

                    <div v-else class="w-full h-full absolute inset-0">
                        <v-chart
                            ref="chart"
                            class="w-full h-full"
                            :option="chartOptions[n - 1]"
                            :loading="loading && error == null"
                            autoresize
                        />
                    </div>
                </div>
            </div>
            <div class="flex flex-col gap-2 h-full" v-if="chartConfig[n - 1]['type'] === 'warning'">
                <div
                    class="flex-1"
                    :class="summaryData[chartConfig[n - 1]['data']] < 1 ? 'bg-primary/5' : 'bg-red-500/5'"
                >
                    <div class="flex flex-col items-center justify-between h-full text-center p-6 ">
                        <span class="text-sm font-mono tracking-tight leading-tight text-gray-500 font-light uppercase">
                            {{ summaryData[chartConfig[n - 1]['data']] < 1 ? 'No' : summaryData[chartConfig[n - 1]['data']] }} {{ chartConfig[n-1]['text'] }} {{ summaryData['period'] }}
                        </span>
                        <component
                            :is="summaryData[chartConfig[n - 1]['data']] > 0 ? 'XCircle' : 'CheckCircle'"
                            :class="summaryData[chartConfig[n - 1]['data']] > 0 ? 'text-red-500' : 'text-primary'"
                            class="size-24 mb-3"
                        />
                        <Link
                            :href="chartConfig[n - 1]['viewUrl']"
                            class="px-4 text-sm py-2 border bg-white border-gray-300 text-gray-600 rounded-md cursor-pointer hover:border-primary transition-all duration-300"
                        >
                            View
                        </Link>
                    </div>
                </div>
            </div>
        </template>
    </Card>

</template>

<script>
import axios from "axios";
import {useFormatter} from "@/Composables/useFormatter.js";
import VChart from "vue-echarts";
import Card from "@/Components/Card.vue";
import {use} from "echarts/core";
import {CanvasRenderer} from "echarts/renderers";
import {BarChart, LineChart} from "echarts/charts";
import {
    DataZoomComponent,
    GridComponent,
    LegendComponent,
    TitleComponent,
    ToolboxComponent,
    TooltipComponent
} from "echarts/components";
import {Loader2, CheckCircle, XCircle} from 'lucide-vue-next';
import {Link} from "@inertiajs/vue3";

use([
    CanvasRenderer,
    BarChart,
    LineChart,
    TitleComponent,
    TooltipComponent,
    GridComponent,
    LegendComponent,
    ToolboxComponent,
    DataZoomComponent
])

export default {
    name: "NewEventsCharts",
    components: {Link, Card, VChart, Loader2, CheckCircle, XCircle},
    props: {
        title: {
            type: String,
            default: null,
        },
        analyticsUrl: {
            type: String,
            required: true,
        },
    },
    data() {
        return {
            summaryData: null,
            dates: null,
            chartData: null,
            loading: true,
            error: null,
            chartSeries: null,
            chartCount: 1,
            chartOptions: [],
            chartConfig: [],
        }
    },
    methods: {
        async fetchData() {
            this.loading = true
            this.error = null

            try {
                let response = await axios.get(this.analyticsUrl);
                this.chartData = response.data.time_series;
                this.summaryData = response.data.summary;
                this.dates = this.chartData.map(item => item.datetime);
                this.chartConfig = response.data.config;
                this.chartCount = response.data.config.length;

                this.setChartData();

            }
            catch (err) {
                console.log(err);
                this.error = 'Failed to load chart data';
            }
            finally {
                this.loading = false
            }
        },
        setChartData: function () {
            let data = [];
            for (let i = 0; i < this.chartConfig.length; i++) {
                data.push([]);
                if (this.chartConfig[i]['type'] !== 'chart') continue;
                for (let j = 0; j < this.chartConfig[i]['series'].length; j++) {
                    let item = this.chartConfig[i]['series'][j];
                    let seriesData = [];

                    if (Array.isArray(item)) {
                        seriesData = this.combineValues(
                            item[0] ? this.chartData.map(row => row[item[0]]) : null,
                            item[1] ? this.chartData.map(row => row[item[1]]) : null,
                            item[2] ? this.chartData.map(row => row[item[2]]) : null,
                            item[3] ? this.chartData.map(row => row[item[3]]) : null,
                        );
                    } else {
                        seriesData = this.chartData.map(row => row[item])
                    }

                    data[i].push(seriesData);
                }
            }

            this.chartSeries = data;
            this.chartData = [];
            for (let i = 0; i < this.chartConfig.length; i++) {
                if (this.chartConfig[i]['type'] !== 'chart') {
                    this.chartOptions.push(null);
                    continue;
                }
                let config = this.getChartConfig(i);
                this.chartOptions.push(config);
            }
        },
        formatValue(value, type) {
            let output = value;
            switch (type ?? "") {
                case "number":
                    return output ? this.formatNumber(output, 0) : "0";
                case "duration":
                    return output ? this.formatDuration(output) : "N/A";
                default:
                    return output;
            }
        },
        getChartConfig(id) {
            let max = 0;
            let interval = 0;

            if (this.chartConfig[id]['chartType'] === "bar") {
                let combined = this.combineValues(
                    this.chartSeries[id][0] ?? null,
                    this.chartSeries[id][1] ?? null,
                    this.chartSeries[id][2] ?? null,
                    this.chartSeries[id][3] ?? null
                );

                max = this.findMaxWithBuffer(combined);
                interval = this.getInterval(0, max, 5);
            }
            else {
                max = this.findMaxWithBuffer([
                    ...(this.chartSeries[id][0] ?? []),
                    ...(this.chartSeries[id][1] ?? []),
                    ...(this.chartSeries[id][2] ?? []),
                    ...(this.chartSeries[id][3] ?? []),
                ]);
                interval = this.getInterval(0, max, 5);
            }

            return {
                tooltip: {
                    trigger: 'axis',
                    formatter: (params) => {
                        let date = this.formatDateTime(params[0].axisValue);
                        let valueTitles = [];
                        for (let i = 0; i < params.length; i++) {
                            let output = this.formatValue(params[i].value, this.chartConfig[id]['seriesTypes'][i] );
                            valueTitles.push(this.chartConfig[id]['seriesTitles'][i] + ": <strong>" + output.toString() + "</strong>");
                        }

                        return `${date}<br/>${valueTitles.join("<br/>")}`;
                    }
                },
                grid: {
                    left: '0%',
                    right: '0%',
                    bottom: '0%',
                    top: '0%',
                    containLabel: false
                },
                xAxis: {
                    type: 'category',
                    data: this.dates,
                    show: false,
                },
                yAxis: {
                    type: 'value',
                    min: 0,
                    max: max,
                    interval: interval,
                    minInterval: interval,
                },
                series: this.chartConfig[id]['series'].map((item, index) => {
                    const seriesItem = {
                        name: this.chartConfig[id]['seriesTitles'][index],
                        data: this.chartSeries[id][index],
                        type: this.chartConfig[id]['chartType'],
                        showSymbol: true,
                        itemStyle: {
                            color: this.chartConfig[id]['colors'][index],
                        }
                    };

                    if (this.chartConfig[id]['chartType'] === "line") {
                        seriesItem.smooth = true;
                    }

                    if (this.chartConfig[id]['chartType'] === "bar") {
                        seriesItem.stack = 'total';
                    }

                    return seriesItem;
                }),
            }
        },
        getHeaderValue(header, format)
        {
            let value = 0;
            if (Array.isArray(header)) {
                let values = [
                    header[0] ? Number(this.summaryData[header[0]]) : 0,
                    header[1] ? Number(this.summaryData[header[1]]) : 0,
                    header[2] ? Number(this.summaryData[header[2]]) : 0,
                    header[3] ? Number(this.summaryData[header[3]]) : 0,
                ];
                value = values[0] + values[1] + values[2] + values[3];
            } else {
                value = this.summaryData[header];
            }

            return this.formatValue(value, format)
        },
        findMaxWithBuffer(values) {
            const allValues = values
                .filter(val => val !== null && val !== undefined)
                .map(val => Number(val));

            const max = Math.max(...allValues);
            return Math.max(max * 1.1, 10);
        },
        getInterval(min, max, count) {
            return ( max - min ) / count;
        },
        combineValues(first, second = null, third = null, fourth = null) {
            return first.map((val, index) => {
                let num1 = Number(val) || 0;
                let num2 = second ? (Number(second[index]) || 0) : 0;
                let num3 = third ? (Number(third[index]) || 0) : 0;
                let num4 = fourth ? (Number(fourth[index]) || 0) : 0;
                return num1 + num2 + num3 + num4;
            });
        }
    },
    mounted() {
        this.fetchData();
    },
    setup() {
        const { formatDateTime, formatNumber, formatDuration } = useFormatter();
        return {
            formatDateTime, formatNumber, formatDuration
        }
    }
}
</script>
