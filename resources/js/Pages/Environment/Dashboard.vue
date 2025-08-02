<template>
    <Layout title="Dashboard">
        <template #actions>
            <ReportingPeriod />
        </template>
    </Layout>
</template>

<script>
import {defineComponent} from 'vue'
import Layout from "@/Layouts/Web/Layout.vue";
import ReportingPeriod from "@/Components/Analytics/ReportingPeriod.vue";

export default defineComponent({
    name: "Dashboard",
    components: {ReportingPeriod, Layout}
})
</script>
