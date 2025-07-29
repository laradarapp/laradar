<template>
    <div class="overflow-x-auto rounded-xl">
        <table class="w-full">
            <thead class="bg-gray-50">
            <tr class="border-b border-gray-200">
                <th
                    v-for="(column, index) in columns"
                    :key="index"
                    class="px-6 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider"
                    :class="column.class"
                >
                    {{ column.label }}
                </th>
            </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
            <tr v-for="(row, rowIndex) in data" :key="rowIndex" class="hover:bg-gray-50 duration-150 transition-all">
                <td
                    v-for="(column, colIndex) in columns"
                    :key="colIndex"
                    class="px-6 py-4 text-sm text-gray-900 border-b border-gray-200"
                    :class="column.class"
                >
                    <!-- Slot for custom cell content -->
                    <slot
                        v-if="$slots[`cell-${column.key}`]"
                        :name="`cell-${column.key}`"
                        :row="row"
                        :value="getNestedValue(row, column.key)"
                        :index="rowIndex"
                    />
                    <!-- Default cell content -->
                    <span v-else>{{ getNestedValue(row, column.key) }}</span>
                </td>
            </tr>
            <!-- Empty state -->
            <tr v-if="data.length === 0">
                <td :colspan="columns.length" class="px-6 py-4 text-center text-sm text-gray-500">
                    <slot name="empty">No data available</slot>
                </td>
            </tr>
            </tbody>
        </table>
        <div v-if="pagination" class="px-6 py-3">
            <div class="flex items-center justify-between">
                <div class="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
                    <div>
                        <p class="text-sm text-gray-400">
                            Showing
                            <span class="font-medium">{{ pagination.to }}</span>
                            of
                            <span class="font-medium">{{ pagination.total }}</span>
                            result(s)
                        </p>
                    </div>
                    <div class="flex flex-row items-center gap-2 text-gray-500">
                        <button
                            @click="navigateTo(pagination.first_page_url)"
                            :disabled="pagination.current_page === 1"
                            class="inline-flex items-center border border-gray-300 rounded-md px-3 py-2 shadow-sm transition-all duration-300"
                            :class="{
                                'hover:bg-gray-100 cursor-pointer': pagination.current_page !== 1,
                                'opacity-50 cursor-not-allowed': pagination.current_page === 1
                            }"
                        >
                            <ChevronsLeft class="h-4 w-4" />
                        </button>
                        <button
                            @click="navigateTo(pagination.prev_page_url)"
                            :disabled="pagination.current_page === 1"
                            class="inline-flex items-center border border-gray-300 rounded-md px-3 py-2 shadow-sm transition-all duration-300"
                            :class="{
                                'hover:bg-gray-100 cursor-pointer': pagination.current_page !== 1,
                                'opacity-50 cursor-not-allowed': pagination.current_page === 1
                            }"
                        >
                            <ChevronLeft class="h-4 w-4" />
                        </button>
                        <span class="text-gray-800 text-sm font-medium tracking-tight px-1">Page {{ pagination.current_page}}</span>
                        <button
                            @click="navigateTo(pagination.next_page_url)"
                            :disabled="pagination.current_page === pagination.last_page"
                            class="inline-flex items-center border border-gray-300 rounded-md px-3 py-2 shadow-sm transition-all duration-300"
                            :class="{
                                'hover:bg-gray-100 cursor-pointer': pagination.current_page !== pagination.last_page,
                                'opacity-50 cursor-not-allowed': pagination.current_page === pagination.last_page
                            }"
                        >
                            <ChevronRight class="h-4 w-4" />
                        </button>
                        <button
                            @click="navigateTo(pagination.last_page_url)"
                            :disabled="pagination.current_page === pagination.last_page"
                            class="inline-flex items-center border border-gray-300 rounded-md px-3 py-2 shadow-sm transition-all duration-300"
                            :class="{
                                'hover:bg-gray-100 cursor-pointer': pagination.current_page !== pagination.last_page,
                                'opacity-50 cursor-not-allowed': pagination.current_page === pagination.last_page
                            }"
                        >
                            <ChevronsRight class="h-4 w-4" />
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
import { Link, router } from '@inertiajs/vue3'
import { ChevronLeft, ChevronsLeft, ChevronRight, ChevronsRight } from 'lucide-vue-next'

export default {
    name: 'GenericTable',
    components: {
        Link,
        ChevronLeft,
        ChevronsLeft,
        ChevronRight,
        ChevronsRight
    },
    props: {
        columns: {
            type: Array,
            required: true,
            validator: (columns) => {
                return columns.every(col => col.key)
            }
        },
        rows: {
            type: Object,
            required: true
        },
        pagination: {
            type: Object,
            default: null
        },
        preserveState: {
            type: Boolean,
            default: true
        },
        preserveScroll: {
            type: Boolean,
            default: true
        },
    },
    computed: {
        data() {
            if (this.pagination && this.pagination.data) {
                return this.pagination.data
            }
            return this.rows
        },
    },
    methods: {
        getNestedValue(obj, path) {
            return path.split('.').reduce((acc, part) => acc && acc[part], obj)
        },

        navigateTo(url) {
            if (url) {
                router.visit(url, {
                    preserveState: this.preserveState,
                    preserveScroll: this.preserveScroll
                });
            }
        }
    }
}
</script>

<style scoped>
/* Make compact columns fit their content */
th:has(+ th),
td:has(+ td) {
    width: auto;
}

/* For browsers that don't support :has() */
.compact-column {
    width: 1px;
    white-space: nowrap;
}
</style>
