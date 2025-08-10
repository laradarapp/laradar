<template>
    <Layout title="Dashboard">
        <template #actions>
            <ReportingPeriod />
        </template>
        <div class="space-y-6">
            <NewEventsCharts
                v-for="(chart, index) in charts"
                :key="index"
                :title="chart['title']"
                :analytics-url="chart['url']"
            />
        </div>

    </Layout>
</template>

<script>
import {defineComponent} from 'vue'
import Layout from "@/Layouts/Web/Layout.vue";
import ReportingPeriod from "@/Components/Analytics/ReportingPeriod.vue";
import NewEventsCharts from "@/Components/Analytics/Events/NewEventsCharts.vue";

export default defineComponent({
    name: "Dashboard",
    components: {NewEventsCharts, ReportingPeriod, Layout},
    props: {
        charts: Array
    }
})
</script>
