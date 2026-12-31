<script setup>
defineProps({
    title: { type: String, required: true },
    description: { type: String, default: null },
});
</script>

<template>
    <section class="flex w-190 flex-col gap-4 rounded-lg border border-line bg-surface p-4">
        <div class="flex flex-col gap-1">
            <h2 class="text-sm font-semibold">{{ title }}</h2>
            <p v-if="description" class="text-[13px] text-ink-muted">{{ description }}</p>
        </div>
        <slot />
    </section>
</template>
