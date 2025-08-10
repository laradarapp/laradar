<template>
    <div class="space-y-3">
        <div class="flex flex-row justify-between items-center px-1">
            <div class="uppercase text-gray-600 font-semibold tracking-tighter">
                {{ title }}
            </div>
            <DataSearch
                :placeholder="`Search ${plural}`"
                :only="[propName]"
            />
        </div>
        <div class="overflow-x-auto rounded-xl text-sm font-mono text-gray-600 border border-gray-300">
            <table class="w-full table-fixed">
                <thead class="bg-gray-50">
                <tr class="border-b border-gray-200 text-left">
                    <th
                        v-for="(column, index) in columns"
                        :key="index"
                        class="px-6 py-5 text-xs font-medium text-gray-500 uppercase tracking-wider"
                        :class="[column.class, { 'cursor-pointer': column.sortable }]"
                        :style="column.style"
                        @click="sortBy(column)"
                    >
                        <div class="inline-flex items-center gap-1">
                            <span>{{ column.label }}</span>
                            <ChevronDown
                                v-if="sort && sort.column === column.key"
                                class="size-3 text-gray-700 transition duration-300"
                                :class="[{'rotate-180': sort.direction === 'DESC'}]"
                            />
                        </div>
                    </th>
                </tr>

                </thead>
                <tbody class="divide-y divide-gray-200">
                <tr
                    v-for="(row, rowIndex) in data"
                    :key="rowIndex"
                    class="hover:bg-gray-50 duration-150 transition-all w-fit"
                    :class="{'cursor-pointer': link !== null}"
                    @click="link !== null ? navigateToFull(link(row)) : null"
                >
                    <td
                        v-for="(column, colIndex) in columns"
                        :key="colIndex"
                        class="px-6 py-4 border-b border-gray-200"
                        :class="column.class"
                        :style="column.style"
                    >
                        <div v-if="shouldTruncate(column)" class="truncate">
                            <slot
                                v-if="$slots[`cell-${column.key}`]"
                                :name="`cell-${column.key}`"
                                :row="row"
                                :value="getNestedValue(row, column)"
                                :index="rowIndex"
                            />
                            <span v-else :title="getNestedValue(row, column)">{{ getNestedValue(row, column) }}</span>
                        </div>
                        <template v-else>
                            <slot
                                v-if="$slots[`cell-${column.key}`]"
                                :name="`cell-${column.key}`"
                                :row="row"
                                :value="getNestedValue(row, column)"
                                :index="rowIndex"
                            />
                            <span v-else>{{ getNestedValue(row, column) }}</span>
                        </template>
                    </td>
                </tr>
                <tr v-if="data.length === 0">
                    <td :colspan="columns.length" class="px-6 py-8 text-center text-sm text-gray-400 border-b border-gray-200 uppercase tracking-tighter">
                        <slot name="empty">No data available</slot>
                    </td>
                </tr>
                </tbody>
            </table>
            <div v-if="pagination && pagination.last_page > 1" class="px-6 py-3 font-sans bg-gray-50">
                <div class="flex items-center justify-between">
                    <div class="hidden sm:flex-1 sm:flex sm:items-center sm:justify-between">
                        <div>
                            <p class="text-sm text-gray-500">
                                Showing from
                                <span class="font-medium">{{ pagination.from }}</span>
                                to
                                <span class="font-medium">{{ pagination.to }}</span>
                                of
                                <span class="font-medium">{{ pagination.total }}</span>
                                <span v-if="pagination.total === 1"> result</span>
                                <span v-else> results</span>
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
                            <span class="text-gray-500 text-sm font-medium tracking-tight px-1 upper">Page {{ pagination.current_page}}</span>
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
    </div>
</template>

<script>
import { Link, router } from '@inertiajs/vue3'
import { ChevronLeft, ChevronsLeft, ChevronRight, ChevronsRight, ChevronDown } from 'lucide-vue-next'
import {useFormatter} from "@/Composables/useFormatter.js";
import DataSearch from "@/Components/Analytics/Events/DataSearch.vue";

export default {
    name: 'InlineTable',
    components: {
        DataSearch,
        Link,
        ChevronLeft,
        ChevronsLeft,
        ChevronRight,
        ChevronsRight,
        ChevronDown,
    },
    props: {
        plural: String,
        title: String,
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
        sort: {
            type: Object,
            default: null
        },
        propName: {
            type: String,
            required: true
        },
        preserveState: {
            type: Boolean,
            default: true
        },
        preserveScroll: {
            type: Boolean,
            default: true
        },
        link: {
            type: Function,
            required: false,
            default: null,
        }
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
        sortBy(column) {
            if (column.sortable !== true || this.sort === null) return;

            const currentUrl = new URL(window.location.href);
            if (this.sort.column === column.key) {
                currentUrl.searchParams.set(
                    "sortDir",
                    (this.sort.direction === 'ASC') ? "DESC" : "ASC"
                );
            }
            else {
                currentUrl.searchParams.set("sortBy", column.key);
                currentUrl.searchParams.set("sortDir", "ASC");
            }

            router.visit(currentUrl.toString(), {
                preserveState: this.preserveState,
                preserveScroll: this.preserveScroll,
                only: [this.propName]
            });
        },
        getNestedValue(obj, column) {
            let value = column.key.split('.').reduce((acc, part) => acc && acc[part], obj);

            if (column.type === "route") {
                const urlObj = new URL(value);
                return urlObj.pathname;
            }

            if (column.type === "datetime") {
                return this.formatDateTime(value, 'short');
            }

            if (column.type === 'microseconds') {
                if (value === undefined) {
                    value = 0;
                }

                return this.formatDuration(value);
            }

            if (column.type === 'number') {
                if (value === undefined) {
                    value = 0;
                }

                return this.formatNumber(value);
            }
            return value;
        },

        shouldTruncate(column) {
            if (!column.class) return false;

            if (typeof column.class === 'string') {
                return column.class.includes('truncate');
            }

            if (Array.isArray(column.class)) {
                return column.class.some(c => c.includes('truncate'));
            }

            return false;
        },

        navigateTo(url) {
            if (url) {
                router.visit(url, {
                    preserveState: this.preserveState,
                    preserveScroll: this.preserveScroll,
                    only: [this.propName]
                });
            }
        },
        navigateToFull(url) {
            if (url) {
                router.visit(url, {
                    preserveState: false,
                    preserveScroll: false,
                });
            }
        }
    },
    setup() {
        const { formatDuration, formatNumber, formatDateTime } = useFormatter();

        return {
            formatDuration, formatNumber, formatDateTime
        }
    }
}
</script>
