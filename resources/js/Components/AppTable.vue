<script setup>
import { computed, ref, watch } from 'vue';
import { ChevronDown, ChevronRight, ChevronUp, Search } from '@lucide/vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import { formatCount, formatNumberOf } from '@/composables/formatCount.js';
import { sortsDescending } from '@/composables/sortOrder.js';
import { onVisitEnd, typed, useEventQuery } from '@/composables/useEventQuery.js';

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
    // What opens below a row, for the name of its button, given the row. It makes every row open with a click, for which
    // the table emits "toggle" with its key, unless it gives null for the row.
    openLabel: { type: Function, default: null },
    // The rest makes it the table of an event page, with an order, pages, and a search if there is a label for it.
    // { search, sort, descending }
    query: { type: Object, default: null },
    // { total, page, per_page, last_page: where "Next" ends, unless that is where the rows do (optional) }
    paging: { type: Object, default: null },
    // one of what the rows are, and several, such as ['route', 'routes']
    noun: { type: Array, default: null },
    searchLabel: { type: String, default: null },
    // { prop, page }: the prop that holds these rows, and the parameter of their page, unless they are those of "table"
    // (see useEventQuery)
    list: { type: Object, default: undefined },
});

const emit = defineEmits(['toggle']);

const eventQuery = props.query ? useEventQuery(props.list) : null;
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

// After a search that failed. A text that is still being typed stays, and so does a space at its end.
if (props.searchLabel) {
    onVisitEnd(() => {
        if (typed.value.search === undefined && search.value.trim() !== props.query.search) {
            search.value = props.query.search;
        }
    });
}

const columnCount = computed(() => props.columns.length + (props.openLabel ? 1 : 0));

function isSorted(column) {
    return props.query !== null && column.sortable && props.query.sort === column.key;
}

function ariaSort(column) {
    if (!isSorted(column)) {
        return undefined;
    }

    return props.query.descending ? 'descending' : 'ascending';
}

// A link in the row leads elsewhere, and leaves the row as it is.
function toggle(event, row) {
    if (!event.target.closest?.('a')) {
        emit('toggle', row[props.rowKey]);
    }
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
            <div class="flex items-center gap-3">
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
                <!-- Its function `filter` changes the query string, along with a search that still waits. -->
                <slot name="filter" :filter="eventQuery.filter" />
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
                    <th v-if="openLabel" scope="col" class="w-11"><span class="sr-only">Details</span></th>
                </tr>
            </thead>
            <tbody>
                <template v-for="row in rows" :key="row[rowKey]">
                    <!-- The click on the button arrives here too. -->
                    <tr
                        class="relative border-t border-line"
                        :class="[
                            rowClass,
                            {
                                'bg-sunken': isOpen(row[rowKey]),
                                'cursor-pointer hover:bg-sunken': openLabel?.(row),
                                'shadow-[inset_2px_0_0_var(--accent)]': openLabel?.(row) && isOpen(row[rowKey]),
                            },
                        ]"
                        v-on="openLabel?.(row) ? { click: (event) => toggle(event, row) } : {}"
                    >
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
                        <td v-if="openLabel" class="pr-3">
                            <button
                                v-if="openLabel(row)"
                                type="button"
                                class="ml-auto flex size-5 items-center justify-center text-ink-muted hover:text-ink"
                                :aria-expanded="isOpen(row[rowKey])"
                                :aria-label="openLabel(row)"
                            >
                                <component
                                    :is="isOpen(row[rowKey]) ? ChevronDown : ChevronRight"
                                    class="size-[13px]"
                                    :stroke-width="1.8"
                                    aria-hidden="true"
                                />
                            </button>
                        </td>
                    </tr>
                    <tr v-if="isOpen(row[rowKey])" class="bg-sunken">
                        <td :colspan="columnCount" class="p-0"><slot name="detail" :row="row" /></td>
                    </tr>
                </template>
                <tr v-if="rows.length === 0" class="h-11 border-t border-line">
                    <td :colspan="columnCount" class="px-4 text-ink-muted">{{ empty }}</td>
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
