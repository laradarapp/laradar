<script setup>
import { ref, watch } from 'vue';
import { ChevronDown, ChevronUp, Search } from '@lucide/vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import { formatCount, formatNumberOf } from '@/composables/formatCount.js';
import { sortsDescending } from '@/composables/sortOrder.js';
import { useEventQuery } from '@/composables/useEventQuery.js';

const props = defineProps({
    // { key, label, align: 'right' (optional), class: applied to the column's header (optional),
    //   cell: classes of its cells, or a function of the value that returns them (optional),
    //   format: a function of the value that returns the text (optional), sortable (optional),
    //   tone: a function of the value that returns that of a badge around the text (optional) }
    columns: { type: Array, required: true },
    rows: { type: Array, required: true },
    rowKey: { type: String, required: true },
    empty: { type: String, required: true },
    rowClass: { type: String, default: 'h-11' },
    // Whether the slot `detail` is shown below a row, given its key.
    isOpen: { type: Function, default: () => false },
    // The rest makes it the table of an event page, with an order, pages, and a search if there is a label for it.
    // { search, sort, descending }
    query: { type: Object, default: null },
    // { total, page, per_page, last_page: where "Next" ends, unless that is where the rows do (optional) }
    paging: { type: Object, default: null },
    // one of what the rows are, and several, such as ['route', 'routes']
    noun: { type: Array, default: null },
    searchLabel: { type: String, default: null },
});

const eventQuery = props.query ? useEventQuery() : null;
const search = ref(props.query?.search ?? '');

// "Back" changes the search without typing.
watch(
    () => props.query?.search,
    (current, previous) => {
        if (search.value.trim() === previous) {
            search.value = current;
        }
    },
);

function isSorted(column) {
    return props.query !== null && column.sortable && props.query.sort === column.key;
}

function ariaSort(column) {
    if (!isSorted(column)) {
        return undefined;
    }

    return props.query.descending ? 'descending' : 'ascending';
}

function type(event) {
    search.value = event.target.value;
    eventQuery.search(search.value.trim());
}

function cellClass(column, row) {
    return typeof column.cell === 'function' ? column.cell(row[column.key]) : column.cell;
}

function rangeText() {
    const { total, page, per_page: perPage } = props.paging;
    const first = (page - 1) * perPage + 1;

    return `${formatCount(first)} to ${formatCount(first + props.rows.length - 1)} of ${formatNumberOf(total, props.noun)}`;
}
</script>

<template>
    <!-- The label of a chart in a cell stays inside data-card, and above the rows but not above the rest of the page. -->
    <div data-card class="isolate overflow-hidden rounded-lg border border-line bg-surface">
        <slot name="heading" />
        <div v-if="searchLabel" class="flex h-13 items-center justify-between border-b border-line px-4">
            <div class="relative">
                <Search
                    class="pointer-events-none absolute top-[9px] left-3 size-3.5 text-ink-faint"
                    :stroke-width="1.8"
                    aria-hidden="true"
                />
                <input
                    type="search"
                    :value="search"
                    :placeholder="searchLabel"
                    :aria-label="searchLabel"
                    maxlength="200"
                    class="h-8 w-75 rounded-md border border-line bg-page pr-3 pl-[34px] text-[13px] text-ink placeholder:text-ink-faint"
                    @input="type"
                />
            </div>
            <p class="text-xs text-ink-muted" aria-live="polite">{{ formatNumberOf(paging.total, noun) }}</p>
        </div>
        <table class="w-full text-[13px]" :class="{ 'table-fixed': query }">
            <thead>
                <tr class="h-9 text-xs text-ink-muted">
                    <th
                        v-for="column in columns"
                        :key="column.key"
                        scope="col"
                        class="px-1.5 font-medium first:pl-4 last:pr-4"
                        :class="[column.align === 'right' ? 'text-right' : 'text-left', column.class]"
                        :aria-sort="ariaSort(column)"
                    >
                        <button
                            v-if="column.sortable"
                            type="button"
                            class="inline-flex items-center gap-1 hover:text-ink"
                            :class="{ 'font-semibold text-ink': isSorted(column) }"
                            @click="eventQuery.sort(column.key, sortsDescending(query, column))"
                        >
                            {{ column.label }}
                            <component
                                :is="query.descending ? ChevronDown : ChevronUp"
                                v-if="isSorted(column)"
                                class="size-3"
                                :stroke-width="1.8"
                                aria-hidden="true"
                            />
                        </button>
                        <template v-else>{{ column.label }}</template>
                    </th>
                </tr>
            </thead>
            <tbody>
                <template v-for="row in rows" :key="row[rowKey]">
                    <tr class="relative border-t border-line" :class="[rowClass, { 'bg-sunken': isOpen(row[rowKey]) }]">
                        <td
                            v-for="column in columns"
                            :key="column.key"
                            class="px-1.5 first:pl-4 last:pr-4"
                            :class="[column.align === 'right' ? 'text-right tabular-nums' : 'text-left', cellClass(column, row)]"
                        >
                            <slot :name="column.key" :row="row">
                                <AppBadge v-if="column.tone" :tone="column.tone(row[column.key])">
                                    {{ column.format(row[column.key]) }}
                                </AppBadge>
                                <template v-else>{{ column.format ? column.format(row[column.key]) : row[column.key] }}</template>
                            </slot>
                        </td>
                    </tr>
                    <tr v-if="isOpen(row[rowKey])" class="bg-sunken">
                        <td :colspan="columns.length" class="p-0"><slot name="detail" :row="row" /></td>
                    </tr>
                </template>
                <tr v-if="rows.length === 0" class="h-11 border-t border-line">
                    <td :colspan="columns.length" class="px-4 text-ink-muted">{{ empty }}</td>
                </tr>
            </tbody>
        </table>
        <div v-if="query && rows.length > 0" class="flex h-12 items-center justify-between border-t border-line px-4">
            <p class="text-xs text-ink-muted">{{ rangeText() }}</p>
            <div class="flex gap-2">
                <AppButton variant="secondary" size="small" :disabled="paging.page === 1" @click="eventQuery.goTo(paging.page - 1)">
                    Previous
                </AppButton>
                <AppButton
                    variant="secondary"
                    size="small"
                    :disabled="paging.page >= (paging.last_page ?? Math.ceil(paging.total / paging.per_page))"
                    @click="eventQuery.goTo(paging.page + 1)"
                >
                    Next
                </AppButton>
            </div>
        </div>
    </div>
</template>
