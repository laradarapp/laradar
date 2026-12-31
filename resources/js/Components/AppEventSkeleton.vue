<script setup>
defineProps({
    // the number of figures beside the chart
    figures: { type: Number, required: true },
});

const names = ['w-65', 'w-85', 'w-55', 'w-75', 'w-95', 'w-60'];
</script>

<template>
    <div class="flex flex-col gap-4 motion-safe:animate-pulse" role="status">
        <span class="sr-only">Loading</span>
        <div class="rounded-lg border border-line bg-surface">
            <div class="flex h-11 items-center border-b border-line px-4"><span class="h-3 w-45 rounded bg-skeleton" /></div>
            <div class="flex h-[234px]">
                <div v-if="figures > 0" class="flex w-[330px] shrink-0 flex-col justify-between border-r border-line p-4">
                    <div class="flex flex-col gap-2.5">
                        <span class="h-2.5 w-22.5 rounded bg-skeleton" />
                        <span class="h-7 w-37.5 rounded bg-skeleton" />
                    </div>
                    <div class="grid grid-cols-2 gap-x-4 gap-y-4">
                        <div v-for="figure in figures - 1" :key="figure" class="flex flex-col gap-2">
                            <span class="h-2.5 w-22.5 rounded bg-skeleton" />
                            <span class="h-3.5 w-15 rounded bg-skeleton" />
                        </div>
                    </div>
                </div>
                <div class="flex-1 p-4"><span class="block h-full rounded bg-skeleton" /></div>
            </div>
        </div>
        <div class="rounded-lg border border-line bg-surface">
            <div class="flex h-13 items-center justify-between px-4">
                <span class="h-7.5 w-65 rounded bg-skeleton" />
                <span class="h-3 w-22.5 rounded bg-skeleton" />
            </div>
            <div v-for="name in names" :key="name" class="flex h-11 items-center gap-10 border-t border-line px-4">
                <span class="mr-auto h-3 rounded bg-skeleton" :class="name" />
                <span v-for="number in 3" :key="number" class="h-3 w-12.5 rounded bg-skeleton" />
                <span class="h-3 w-17.5 rounded bg-skeleton" />
            </div>
        </div>
    </div>
</template>
