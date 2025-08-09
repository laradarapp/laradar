<template>
    <Layout :title="title">
        <template #actions>
            <div class="flex items-center justify-between gap-3">
                <TimezoneSelector />
                <ReportingPeriod />
            </div>
        </template>
        <div class="space-y-3">
            <NewEventsCharts :analytics-url="analyticsUrl" />
            <div class="flex flex-row justify-end pr-1">
                <DataSearch
                    :placeholder="`Search ${objectPlural}`"
                    :only="['tableData']"
                />
            </div>
            <Card inner-class="p-0 text-xs" :header="`${tableData.data.total} ${objectPlural}`">
                <GenericTable
                    :columns="tableData.columns"
                    :rows="tableData.data"
                    :pagination="tableData.data"
                    prop-name="tableData"
                    :sort="tableData.sort"
                >
                    <template #empty>No {{ objectPlural }} found</template>
                    <template #cell-user="{ row }" >
                        <span class="mr-8">{{ row.user }}</span>
                        <span class="text-gray-500">{{ row.username }}</span>
                    </template>
                </GenericTable>
            </Card>
        </div>
    </Layout>
</template>

<script>
import GenericTable from "@/Components/GenericTable.vue";
import Layout from "@/Layouts/Web/Layout.vue";
import NewEventsCharts from "@/Components/Analytics/Events/NewEventsCharts.vue";
import TimezoneSelector from "@/Components/Analytics/TimezoneSelector.vue";
import ReportingPeriod from "@/Components/Analytics/ReportingPeriod.vue";
import DataSearch from "@/Components/Analytics/Events/DataSearch.vue";
import Card from "@/Components/Card.vue";

export default {
    name: "Index",
    components: {Card, DataSearch, ReportingPeriod, TimezoneSelector, NewEventsCharts, Layout, GenericTable},
    props: {
        title: String,
        analyticsUrl: String,
        objectPlural: String,
        tableData: Object,
    }
}
</script>
