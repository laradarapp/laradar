<template>
    <Layout class="space-y-4" title="Environments">
        <Card2 header="Environments" inner-class="p-0">
            <GenericTable
                :columns="columns"
                :rows="environments"
                :pagination="environments"
            >
                <template #cell-actions="{row}">
                    <div class="flex justify-end gap-2">
                        <Link :href="'/' + row.id + '/settings'" class="py-2 px-3 border border-gray-300 rounded-md inline-flex items-center" >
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
        </Card2>
        <Card2>
            <template v-for="(n, index) in 100" :key="index">
                <div>Item {{ n }}</div>
            </template>
        </Card2>
    </Layout>
</template>

<script>
import Layout from "@/Layouts/Web/Layout.vue";
import GenericTable from "@/Components/GenericTable.vue";
import {Link} from "@inertiajs/vue3";
import {Eye, Cog} from 'lucide-vue-next';
import Card2 from "@/Components/Card2.vue";

export default {
    name: 'HomePage',
    components: {Card2, Link, GenericTable, Layout, Eye, Cog},
    props: {
        environments: Object,
    },
    data() {
        return {
            columns: [
                { key: 'name', label: 'Name'},
                { key: 'classification', label: 'Classification'},
                { key: 'base_url', label: 'URL'},
                { key: 'actions', label: ''}
            ]
        }
    }
}
</script>
