<script setup>
defineProps({
    // { key, value } of each, with nested keys written with dots. null when it cannot be read
    context: { type: [Array, null], required: true },
    // whether there is more of it than this
    isCut: { type: Boolean, default: false },
});
</script>

<template>
    <div class="flex flex-col gap-1.5 text-xs leading-[1.2]">
        <h3 class="font-medium text-ink-secondary">Context</h3>
        <p v-if="context === null" class="text-ink-muted">This context cannot be read.</p>
        <p v-else-if="context.length === 0" class="text-ink-muted">This line has no context.</p>
        <dl v-else class="flex flex-col gap-1.5 font-mono">
            <div v-for="({ key, value }, index) in context" :key="index" class="flex gap-3">
                <dt class="w-37.5 shrink-0 break-words text-ink-muted">{{ key }}</dt>
                <dd class="min-w-0 break-words whitespace-pre-wrap">{{ value }}</dd>
            </div>
        </dl>
        <p v-if="isCut" class="text-ink-muted">… and more</p>
    </div>
</template>
