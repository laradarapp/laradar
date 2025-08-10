<template>
    <Layout title="Dashboard">
        <template #actions>
            <ReportingPeriod />
        </template>
        <NewEventsCharts title="Activity" :analytics-url="activityChartsUrl" />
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
        activityChartsUrl: String
    }
})
</script>
