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
    name: 'CacheEventsBarChart',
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
                hits: [],
                misses: [],
                deletes: [],
                writes: [],
            },
            required: false
        },
        loading: Boolean,
        error: {
            type: String,
            default: null
        },
    },
    computed: {
        chartOption() {
            return {
                tooltip: {
                    trigger: 'axis',
                    formatter: (params) => {
                        const time = this.formatDateTime(params[0].axisValue)
                        const hits = `Hits: <strong>${parseInt(params[0].value)}</strong>`;
                        const misses = `Misses: <strong>${parseInt(params[1].value)}</strong>`;
                        const others = `Others: <strong>${parseInt(params[2].value)}</strong>`;
                        return `${time}<br/>${hits}<br/>${misses}<br/>${others}`;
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

                },
                series: [{
                    name: 'Hits',
                    data: this.chartData.hits,
                    type: 'bar',
                    stack: 'total',
                    showSymbol: false,
                    itemStyle: {
                        color: 'rgb(16, 185, 129)'
                    },
                },{
                    name: 'Misses',
                    data: this.chartData.misses,
                    type: 'bar',
                    stack: 'total',
                    showSymbol: false,
                    itemStyle: {
                        color: 'rgb(220, 53, 69)'
                    },
                },{
                    name: 'Others',
                    data: this.chartData.others,
                    type: 'bar',
                    stack: 'total',
                    showSymbol: false,
                    itemStyle: {
                        color: 'rgb(174,174,174)'
                    },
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
