<script setup>
defineProps({
    // the number of figures above the chart
    figures: { type: Number, required: true },
});

const names = ['w-65', 'w-85', 'w-55', 'w-75', 'w-95', 'w-60'];
</script>

<template>
    <div class="flex flex-col gap-4 motion-safe:animate-pulse" role="status">
        <span class="sr-only">Loading</span>
        <div v-if="figures > 0" class="flex h-26 rounded-lg border border-line bg-surface px-5 py-[18px]">
            <div v-for="figure in figures" :key="figure" class="flex flex-1 flex-col gap-3">
                <span class="h-2.5 w-22.5 rounded bg-skeleton" />
                <span class="h-[22px] w-30 rounded bg-skeleton" />
                <span class="h-2.5 w-37.5 rounded bg-skeleton" />
            </div>
        </div>
        <div class="flex flex-col gap-4 rounded-lg border border-line bg-surface p-5">
            <span class="h-3.5 w-45 rounded bg-skeleton" />
            <span class="h-30 rounded bg-skeleton" />
        </div>
        <div class="rounded-lg border border-line bg-surface">
            <div class="flex h-13 items-center justify-between px-5">
                <span class="h-7.5 w-65 rounded bg-skeleton" />
                <span class="h-3 w-22.5 rounded bg-skeleton" />
            </div>
            <div v-for="name in names" :key="name" class="flex h-[45px] items-center gap-10 border-t border-line px-5">
                <span class="mr-auto h-3 rounded bg-skeleton" :class="name" />
                <span v-for="number in 3" :key="number" class="h-3 w-12.5 rounded bg-skeleton" />
                <span class="h-3 w-17.5 rounded bg-skeleton" />
            </div>
        </div>
    </div>
</template>
