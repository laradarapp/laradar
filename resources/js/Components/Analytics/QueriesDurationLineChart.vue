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
import { use } from 'echarts/core'
import { CanvasRenderer } from 'echarts/renderers'
import { LineChart } from 'echarts/charts'
import {
    TitleComponent,
    TooltipComponent,
    GridComponent,
    LegendComponent,
    ToolboxComponent,
    DataZoomComponent
} from 'echarts/components'
import VChart from 'vue-echarts'

use([
    CanvasRenderer,
    LineChart,
    TitleComponent,
    TooltipComponent,
    GridComponent,
    LegendComponent,
    ToolboxComponent,
    DataZoomComponent
])

export default {
    name: 'QueriesDurationLineChart',

    components: {
        VChart
    },

    props: {
        chartData: {
            type: Object,
            default: {
                dates: [],
                minimum: [],
                maximum: [],
                average: [],
            },
            required: false
        },
        loading: Boolean,
        error: {
            type: String,
            default: null
        },
    },

    data() {
        return {

        }
    },

    computed: {
        chartOption() {
            return {
                tooltip: {
                    trigger: 'axis',
                    formatter: (params) => {
                        const time = params[0].axisValue
                        const count = params[0].value
                        return `${time}<br/>Count: <strong>${count}</strong>`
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
                series: [
                    {
                        name: "Average",
                        data: this.chartData.average,
                        type: 'line',
                        smooth: true,
                        showSymbol: true,
                        itemStyle: {
                            color: 'rgb(16, 185, 129)'
                        }
                    },
                    {
                        name: "Maximum",
                        data: this.chartData.maximum,
                        type: 'line',
                        smooth: true,
                        showSymbol: true,
                        itemStyle: {
                            color: 'rgb(220, 53, 69)'
                        }
                    }
                ]
            }
        }
    },

    mounted() {

    },
}
</script>
