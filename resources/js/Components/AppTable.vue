<script setup>
defineProps({
    // { key, label, align: 'right' (optional), class: applied to the column's header (optional) }
    columns: { type: Array, required: true },
    rows: { type: Array, required: true },
    rowKey: { type: String, required: true },
    empty: { type: String, required: true },
});
</script>

<template>
    <div class="overflow-hidden rounded-lg border border-line bg-surface">
        <table class="w-full text-[13px]">
            <thead>
                <tr class="h-9 text-xs text-ink-muted">
                    <th
                        v-for="column in columns"
                        :key="column.key"
                        scope="col"
                        class="px-3 font-normal first:pl-5 last:pr-5"
                        :class="[column.align === 'right' ? 'text-right' : 'text-left', column.class]"
                    >
                        {{ column.label }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in rows" :key="row[rowKey]" class="relative h-[45px] border-t border-line">
                    <td
                        v-for="column in columns"
                        :key="column.key"
                        class="px-3 first:pl-5 last:pr-5"
                        :class="column.align === 'right' ? 'text-right tabular-nums' : 'text-left'"
                    >
                        <slot :name="column.key" :row="row">{{ row[column.key] }}</slot>
                    </td>
                </tr>
                <tr v-if="rows.length === 0" class="h-[45px] border-t border-line">
                    <td :colspan="columns.length" class="px-5 text-ink-muted">{{ empty }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
