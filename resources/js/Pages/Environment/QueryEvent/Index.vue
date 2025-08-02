<template>
    <Layout title="Queries">
        <template #actions>
            <ReportingPeriod />
        </template>
        <Card inner-class="p-0 text-xs" :header="queries.total + ' queries'">
            <GenericTable
                :columns="columns"
                :rows="queries"
                :pagination="queries"
            >
                <template #cell-actions="{row}">
                    <div class="flex justify-end gap-2">
                        <Link :href="'/environment/' + environment.id + '/queries/' + row.identifier" class="py-2 px-3 border border-gray-300 rounded-md inline-flex items-center" >
                            <Eye class="text-gray-600 h-4 w-4" />
                        </Link>
                    </div>
                </template>
                <template #empty>
                    <div class="text-center py-4 text-base">
                        <p>No queries found</p>
                    </div>
                </template>
            </GenericTable>
        </Card>
    </Layout>
</template>

<script>
import Layout from "@/Layouts/Web/Layout.vue";
import Card from "@/Components/Card.vue";
import {Cog, Eye, Plus} from "lucide-vue-next";
import GenericTable from "@/Components/GenericTable.vue";
import {Link, usePage} from "@inertiajs/vue3";
import Button from "@/Components/Form/Button.vue";
import ReportingPeriod from "@/Components/Analytics/ReportingPeriod.vue";

export default {
    name: "Index",
    components: {ReportingPeriod, Plus, Button, Link, Cog, GenericTable, Eye, Card, Layout},
    props: {
        queries: Object,
    },
    data() {
        return {
            columns: [
                { key: 'sql', label: 'SQL', class: "font-mono w-[35%] xl:w-[55%] 2xl:w-[60%] truncate", },
                { key: 'connection', label: 'Connection', class: "font-mono text-right" },
                { key: 'count', label: 'Calls', class: 'text-right font-mono', type: 'number' },
                { key: 'total_duration', label: 'Total', class: 'text-right font-mono', type: 'microseconds'},
                { key: 'avg_duration', label: 'Avg', class: 'text-right font-mono', type: 'microseconds'},
                { key: 'actions', label: ''}
            ]
        }
    },
    methods: {

    },
    computed: {
        environment() {
            return usePage().props.currentEnvironment;
        }
    }
}
</script>
