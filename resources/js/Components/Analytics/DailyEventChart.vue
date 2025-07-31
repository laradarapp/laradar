<template>
    <div class="w-full h-full min-h-[200px] relative overflow-hidden">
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
import axios from 'axios'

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
    name: 'DailyEventChart',

    components: {
        VChart
    },

    props: {
        days: {
            type: Number,
            default: 60
        },
    },

    data() {
        return {
            loading: true,
            error: null,
            chartData: {
                dates: [],
                counts: [],
                series: []
            }
        }
    },

    computed: {
        chartOption() {
            return {
                tooltip: {
                    trigger: 'axis',
                    formatter: (params) => {
                        const date = params[0].axisValue
                        const count = params[0].value
                        return `${date}<br/>Events: <strong>${count.toLocaleString()}</strong>`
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
                    boundaryGap: false,
                    data: this.chartData.dates,
                    show: false
                },
                yAxis: {
                    type: 'value',
                    show: false
                },
                series: this.chartData.series.map(serie => ({
                    ...serie,
                    showSymbol: false,
                    lineStyle: {
                        width: 2,
                        color: 'rgb(16, 185, 129)'
                    },
                    areaStyle: {
                        color: 'rgba(16, 185, 129, 0.3)'
                    }
                }))
            }
        }
    },

    mounted() {
        this.fetchData()
    },

    methods: {
        async fetchData() {
            try {
                this.loading = true
                this.error = null

                const response = await axios.get('/data/environment/events', {
                    params: {
                        days: this.days
                    }
                })

                this.chartData = response.data
            } catch (err) {
                this.error = err.response?.data?.message || 'Failed to load chart data'
                console.error('Error fetching chart data:', err)
            } finally {
                this.loading = false
            }
        },

        refresh() {
            this.fetchData()
        }
    }
}
</script>
