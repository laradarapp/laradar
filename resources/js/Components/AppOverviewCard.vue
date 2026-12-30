<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    title: { type: String, required: true },
    // { text, href } of the page with all of them (optional)
    link: { type: Object, default: null },
    rows: { type: Array, required: true },
    empty: { type: String, required: true },
});
</script>

<template>
    <section class="min-w-0 flex-1 rounded-lg border border-line bg-surface">
        <div class="flex h-[46px] items-center justify-between px-5">
            <h2 class="text-sm font-semibold">{{ title }}</h2>
            <Link v-if="link" :href="link.href" class="text-xs font-medium text-accent-ink hover:underline">{{ link.text }}</Link>
        </div>
        <ul>
            <li v-for="row in rows" :key="row.id" class="flex h-13 items-center gap-3 border-t border-line px-5 text-[13px]">
                <slot :row="row" />
            </li>
            <li v-if="rows.length === 0" class="flex h-13 items-center border-t border-line px-5 text-[13px] text-ink-muted">
                {{ empty }}
            </li>
        </ul>
    </section>
</template>
