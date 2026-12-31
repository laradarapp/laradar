<script setup>
defineProps({
    // { label, text }
    rows: { type: Array, required: true },
});
</script>

<template>
    <dl class="border-t border-line text-[13px]">
        <div v-for="row in rows" :key="row.label" class="flex border-b border-line py-3">
            <dt class="w-58 shrink-0 font-medium">{{ row.label }}</dt>
            <dd class="text-ink-muted">{{ row.text }}</dd>
        </div>
    </dl>
</template>
