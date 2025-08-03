<template>
    <div class="w-full h-full min-h-[220px] relative overflow-hidden">
        <div v-if="loading" class="absolute inset-0 flex items-center justify-center">
            <div class="text-gray-500">Loading chart data...</div>
        </div>

        <div v-else-if="error" class="absolute inset-0 flex items-center justify-center">
            <div class="text-red-500">{{ error }}</div>
        </div>

        <div v-else class="w-full h-full absolute inset-0">
            <v-chart
                ref="chart"
                class="w-full h-full"
                :option="chartOption"
                :loading="loading"
                autoresize
            />
        </div>
    </div>
</template>

<script>
import { use } from 'echarts/core';
import { CanvasRenderer } from 'echarts/renderers';
import { BarChart } from 'echarts/charts';
import {
    TitleComponent,
    TooltipComponent,
    GridComponent,
    LegendComponent,
    ToolboxComponent,
    DataZoomComponent
} from 'echarts/components';
import VChart from 'vue-echarts';
import { useFormatter } from "@/Composables/useFormatter.js";
import {useTimezone} from "@/Composables/useTimezone.js";
import {watch} from "vue";

use([
    CanvasRenderer,
    BarChart,
    TitleComponent,
    TooltipComponent,
    GridComponent,
    LegendComponent,
    ToolboxComponent,
    DataZoomComponent
])

export default {
    name: 'QueriesCallsBarChart',
    components: {
        VChart
    },
    setup() {
        const { formatDateTime } = useFormatter();
        return { formatDateTime }
    },
    props: {
        chartData: {
            type: Object,
            default: {
                dates: [],
                counts: [],
                series: []
            },
            required: false
        },
        loading: Boolean,
        error: {
            type: String,
            default: null
        },
    },
    methods: {
        findMaxWithBuffer(values) {
            const allValues = values
                .filter(val => val !== null && val !== undefined)
                .map(val => Number(val));

            const max = Math.max(...allValues);
            return Math.max(max * 1.1, 100);
        },
        getInterval(min, max, count) {
            return ( max - min ) / count;
        }
    },
    computed: {
        chartOption() {
            let max = this.findMaxWithBuffer(this.chartData.counts);
            let interval = this.getInterval(0, max, 5);

            return {
                tooltip: {
                    trigger: 'axis',
                    formatter: (params) => {
                        const time = this.formatDateTime(params[0].axisValue)
                        const count = params[0].value
                        return `${time}<br/>Count: <strong>${count.toLocaleString()}</strong>`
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
                    data: this.chartData.dates,
                    show: false,
                },
                yAxis: {
                    type: 'value',
                    min: 0,
                    max: max,
                    interval: interval,
                    minInterval: interval,
                },
                series: [{
                    data: this.chartData.counts,
                    type: 'bar',
                    showSymbol: false,
                    itemStyle: {
                        color: 'rgb(16, 185, 129)'
                    }
                }]
            }
        }
    },
    watch: {
        timezone() {
            console.log("this has changed");
            if (this.$refs.chart) {
                this.$refs.chart.setOption(this.chartOption, true);
            }
        }
    }
}
</script>
