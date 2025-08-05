<template>
    <Card :columns="2" inner-class="p-0">
        <template #column-1>
            <div class="flex flex-col gap-2">
                <div class="flex flex-row justify-between">
                    <div class="pt-3 px-4 flex flex-col gap-1">
                        <span class="font-mono tracking-tight leading-tight text-gray-500 font-light uppercase text-xs">{{ this.headerTitles[0] }}</span>
                        <span class="font-mono">{{ loading || error != null ? "0" : getHeaderValue(headerValues[0], headerTypes[0]) }}</span>
                    </div>
                    <div class="flex flex-row gap-1">
                        <div class="pt-3 px-4 flex flex-col gap-1 text-right" v-for="(header, index) in subHeaders[0]">
                            <div class="flex items-center justify-end gap-1">
                                <div class="h-2.5 w-1 rounded-md" :style="`background-color: ${colors[0][index]}`"></div>
                                <span class="font-mono tracking-tight leading-tighter text-gray-500 font-light uppercase text-xs">{{ subHeaderTitles[0][index] }}</span>
                            </div>
                            <span class="font-mono">{{ loading || error != null ? "0" : getHeaderValue(header, subHeaderTypes[0][index]) }}</span>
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
                            :option="chartOneData"
                            :loading="loading && error == null"
                            autoresize
                        />
                    </div>
                </div>
            </div>
        </template>
        <template #column-2>
            <div class="flex flex-col gap-2">
                <div class="flex flex-row justify-between">
                    <div class="pt-3 px-4 flex flex-col gap-1">
                        <span class="font-mono tracking-tight leading-tight text-gray-500 font-light uppercase text-xs">{{ this.headerTitles[1] }}</span>
                        <span class="font-mono">{{ loading || error != null ? "0" : getHeaderValue(headerValues[1], headerTypes[1]) }}</span>
                    </div>
                    <div class="flex flex-row gap-1">
                        <div class="pt-3 px-4 flex flex-col gap-1 text-right" v-for="(header, index) in subHeaders[1]">
                            <div class="flex items-center justify-end gap-1">
                                <div class="h-2.5 w-1 rounded-md" :style="`background-color: ${colors[1][index]}`"></div>
                                <span class="font-mono tracking-tight leading-tighter text-gray-500 font-light uppercase text-xs">{{ subHeaderTitles[1][index] }}</span>
                            </div>
                            <span class="font-mono">{{ loading  || error != null ? "0" : getHeaderValue(header, subHeaderTypes[1][index]) }}</span>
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
                            :option="chartTwoData"
                            :loading="loading && error == null"
                            autoresize
                        />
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
    name: "EventsCharts",
    components: {Card, VChart},
    props: {
        analyticsUrl: {
            type: String,
            required: true,
        },
        headerTitles: Array,
        headerValues: Array,
        headerTypes: Array,
        subHeaders: Array,
        subHeaderTitles: Array,
        subHeaderTypes: Array,
        series: Array,
        seriesTitles: Array,
        seriesTypes: Array,
        chartTypes: Array,
        colors: Array,
    },
    data() {
        return {
            summaryData: null,
            dates: null,
            chartData: null,
            loading: true,
            error: null,
            chartSeries: null,
            chartOneData: null,
            chartTwoData: null,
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
                this.setChartData();

            }
            catch (err) {
                this.error = 'Failed to load chart data';
            }
            finally {
                this.loading = false
            }
        },
        setChartData: function () {
            let data = [[], []];
            for (let i = 0; i < this.series.length; i++) {
                for (let j = 0; j < this.series[i].length; j++) {
                    let item = this.series[i][j];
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

            this.chartOneData = this.getChartConfig(0);
            this.chartTwoData = this.getChartConfig(1);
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
            //if (this.loading) return null;
            let max = 0;
            let interval = 0;

            if (this.chartTypes[id] === "bar") {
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
                            let output = this.formatValue(params[i].value, this.seriesTypes[id][i] );
                            valueTitles.push(this.seriesTitles[id][i] + ": <strong>" + output.toString() + "</strong>");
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
                series: this.series[id].map((item, index) => {
                    const seriesItem = {
                        name: this.seriesTitles[id][index],
                        data: this.chartSeries[id][index],
                        type: this.chartTypes[id],
                        showSymbol: true,
                        itemStyle: {
                            color: this.colors[id][index],
                        }
                    };

                    if (this.chartTypes[id] === "line") {
                        seriesItem.smooth = true;
                    }

                    if (this.chartTypes[id] === "bar") {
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
