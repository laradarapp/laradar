<template>
    <Layout class="space-y-4" title="Environments">
        <template #actions>
            <Button size="sm" @click.prevent="addEnvironment"><Plus class="size-4" />Create Environment</Button>
        </template>
        <Card header="Event Ingestion Activity (Last 30 days)" inner-class="p-0">
            <DailyEventChart
                :days="30"
                ref="eventChart"
            />
        </Card>
        <Card header="Environments" inner-class="p-0">
            <GenericTable
                :columns="columns"
                :rows="environments"
                :pagination="environments"
                prop-name="environments"
            >
                <template #cell-actions="{row}">
                    <div class="flex justify-end gap-2">
                        <Link :href="'/environment/' + row.id + '/settings'" class="py-2 px-3 border border-gray-300 rounded-md inline-flex items-center" >
                            <Cog class="text-gray-600 h-4 w-4" />
                        </Link>
                        <Link :href="'/environment/' + row.id + '/dashboard'" class="py-2 px-3 border border-gray-300 rounded-md inline-flex items-center" >
                            <Eye class="text-gray-600 h-4 w-4" />
                        </Link>
                    </div>
                </template>
                <template #cell-base_url="{row}">
                    <a target="_blank" :href="row.base_url" class="truncate font-semibold text-primary hover:text-secondary">{{ row.base_url }}</a>
                </template>
                <template #empty>
                    <div class="text-center py-4">
                        <p>No environments found</p>
                    </div>
                </template>
            </GenericTable>
        </Card>
    </Layout>
</template>

<script>
import Layout from "@/Layouts/Web/Layout.vue";
import GenericTable from "@/Components/GenericTable.vue";
import {Link} from "@inertiajs/vue3";
import {Eye, Cog, Plus} from 'lucide-vue-next';
import Card from "@/Components/Card.vue";
import Button from "@/Components/Form/Button.vue";
import {eventBus} from "@/eventBus.js";
import DailyEventChart from "@/Components/Analytics/DailyEventChart.vue";

export default {
    name: 'HomePage',
    components: {DailyEventChart, Button, Card, Link, GenericTable, Layout, Eye, Cog, Plus},
    props: {
        environments: Object,
    },
    data() {
        return {
            columns: [
                { key: 'name', label: 'Name'},
                { key: 'classification', label: 'Classification'},
                { key: 'base_url', label: 'URL'},
                { key: 'last_month_events', label: 'Last Month', class: 'text-center', type: 'number'},
                { key: 'current_month_events', label: 'This Month', class: 'text-center', type: 'number'},
                { key: 'actions', label: ''}
            ]
        }
    },
    methods: {
        addEnvironment() {
            eventBus.emit('open-environment-dialog');
        }
    }
}
</script>
