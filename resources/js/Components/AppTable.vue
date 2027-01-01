<script setup>
import { computed, ref, useTemplateRef, watch } from 'vue';
import { ChevronDown, ChevronRight, ChevronUp, Search } from '@lucide/vue';
import AppBadge from '@/Components/AppBadge.vue';
import AppButton from '@/Components/AppButton.vue';
import { gridOf } from '@/composables/eventColumns.js';
import { formatCount, formatNumberOf } from '@/composables/formatCount.js';
import { sortsDescending } from '@/composables/sortOrder.js';
import { useDelayed } from '@/composables/useDelayed.js';
import { onVisitEnd, typed, useEventQuery } from '@/composables/useEventQuery.js';
import { useIsAsked } from '@/composables/useIsAsked.js';

const props = defineProps({
    // { key, label, align: 'right' (optional), class: applied to the column's header (optional),
    //   takesRest: whether it gets the room that the others leave, for the one that names the row (optional). With such a column
    //   the table is a grid, and these two count: canBeLong: whether it gives way where there is no room for everything
    //   (optional), width: a fixed one (optional),
    //   cell: classes of its cells, or a function of the value that returns them (optional),
    //   format: a function of the value that returns the text (optional), sortable (optional),
    //   tone: a function of the value that returns that of a badge around the text (optional),
    //   hidesLabel: whether the label is only read aloud (optional) }
    columns: { type: Array, required: true },
    rows: { type: Array, required: true },
    rowKey: { type: String, required: true },
    empty: { type: String, required: true },
    // the height of a row, which for a grid is its least height, as in 'min-h-11'
    rowClass: { type: String, default: null },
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
});

const emit = defineEmits(['toggle']);

const eventQuery = props.query ? useEventQuery() : null;
// Another order, page or search is on its way. Only the rows are old: what asks for it stays as it is, with its focus.
const isOld = props.query ? useIsAsked('table') : ref(false);
const isDimmed = useDelayed(() => isOld.value);
// A browser takes the focus away from what becomes inert. So rows that hold it only refuse the mouse. Their keys still work, which
// is safe: a link leads to the group that it names, and a row that is opened but not in the answer is simply not there.
const body = useTemplateRef('body');
const isInert = ref(false);
watch(isOld, (isOld) => (isInert.value = isOld && !body.value?.contains(document.activeElement)));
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

const grid = computed(() => gridOf(props.columns, props.openLabel !== null));
// In a grid a row has the columns of the table, and what opens below it takes no part in how wide they are.
const line = computed(() => (grid.value ? 'col-span-full grid grid-cols-subgrid items-center' : ''));
const across = computed(() => (grid.value ? 'col-span-full block contain-inline-size' : ''));
const height = computed(() => props.rowClass ?? (grid.value ? 'min-h-11' : 'h-11'));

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

const textOf = ({ key, format }, row) => (format ? format(row[key]) : row[key]);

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
                        class="h-8 w-75 rounded-md border border-field bg-page pr-3 pl-[34px] text-[13px] text-ink placeholder:text-ink-faint"
                        @input="type"
                    />
                </div>
                <!-- Its function `filter` changes the query string, along with a search that still waits. -->
                <slot name="filter" :filter="eventQuery.filter" />
            </div>
            <p class="text-xs text-ink-muted" aria-live="polite">{{ formatNumberOf(paging.total, noun) }}</p>
        </div>
        <!-- Without the roles a grid is no table to a screen reader. -->
        <table class="w-full text-[13px]" :class="{ grid }" :style="grid" role="table">
            <thead :class="{ contents: grid }" role="rowgroup">
                <tr class="h-9 text-xs text-ink-muted" :class="line" role="row">
                    <th
                        v-for="column in columns"
                        :key="column.key"
                        scope="col"
                        class="font-medium first:pl-4 last:pr-4"
                        :class="[
                            column.align === 'right' ? 'text-right whitespace-nowrap' : 'text-left',
                            { 'px-1.5': !grid, truncate: grid && column.align !== 'right' },
                            column.class,
                        ]"
                        role="columnheader"
                        :aria-sort="ariaSort(column)"
                    >
                        <button
                            v-if="column.sortable"
                            type="button"
                            class="relative inline-flex items-center gap-1 hover:text-ink"
                            :class="{ 'text-ink': isSorted(column) }"
                            @click="eventQuery.sort(column.key, sortsDescending(query, column))"
                        >
                            {{ column.label }}
                            <!-- A column must not be wider while it is the sorted one. So there is always room for the chevron, which for
                                 numbers is the space before their column: there are many of them, and the name needs the width. -->
                            <component
                                :is="isSorted(column) && !query.descending ? ChevronUp : ChevronDown"
                                class="shrink-0"
                                :class="[
                                    column.align === 'right' ? 'absolute right-full size-2.5' : 'size-3',
                                    { invisible: !isSorted(column) },
                                ]"
                                :stroke-width="1.8"
                                aria-hidden="true"
                            />
                        </button>
                        <span v-else-if="column.hidesLabel" class="sr-only">{{ column.label }}</span>
                        <template v-else>{{ column.label }}</template>
                    </th>
                    <th v-if="openLabel" scope="col" :class="{ 'w-11': !grid }" role="columnheader"><span class="sr-only">Details</span></th>
                </tr>
            </thead>
            <tbody :class="{ contents: grid, 'pointer-events-none': isOld }" ref="body" role="rowgroup" :inert="isInert">
                <template v-for="row in rows" :key="row[rowKey]">
                    <!-- The click on the button arrives here too. -->
                    <tr
                        class="relative border-t border-line"
                        :class="[
                            line,
                            height,
                            {
                                'is-old': isDimmed,
                                'bg-sunken': isOpen(row[rowKey]),
                                'cursor-pointer hover:bg-sunken': openLabel?.(row),
                                'shadow-[inset_2px_0_0_var(--accent)]': openLabel?.(row) && isOpen(row[rowKey]),
                            },
                        ]"
                        role="row"
                        v-on="openLabel?.(row) ? { click: (event) => toggle(event, row) } : {}"
                    >
                        <td
                            v-for="column in columns"
                            :key="column.key"
                            class="first:pl-4 last:pr-4"
                            :class="[
                                column.align === 'right' ? 'text-right tabular-nums' : 'text-left',
                                grid ? 'truncate' : 'px-1.5',
                                cellClass(column, row),
                            ]"
                            :title="grid && column.canBeLong && !$slots[column.key] ? textOf(column, row) : undefined"
                            role="cell"
                        >
                            <slot :name="column.key" :row="row">
                                <AppBadge v-if="column.tone" :tone="column.tone(row[column.key])">
                                    {{ textOf(column, row) }}
                                </AppBadge>
                                <template v-else>{{ textOf(column, row) }}</template>
                            </slot>
                        </td>
                        <td v-if="openLabel" class="pr-3" role="cell">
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
                    <tr v-if="isOpen(row[rowKey])" class="bg-sunken" :class="[across, { 'is-old': isDimmed }]" role="row">
                        <td :colspan="columnCount" class="p-0" :class="{ block: grid }" role="cell"><slot name="detail" :row="row" /></td>
                    </tr>
                </template>
                <tr v-if="rows.length === 0" class="h-11 border-t border-line" :class="[across, { 'is-old': isDimmed }]" role="row">
                    <td :colspan="columnCount" class="px-4 text-ink-muted" :class="{ 'flex h-full items-center': grid }" role="cell">{{ empty }}</td>
                </tr>
            </tbody>
        </table>
        <div v-if="query && rows.length > 0" class="flex h-12 items-center justify-between border-t border-line px-4">
            <p class="text-xs text-ink-muted" aria-live="polite">{{ rangeText() }}</p>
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
