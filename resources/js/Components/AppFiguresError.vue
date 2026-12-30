<script setup>
import { ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { TriangleAlert } from '@lucide/vue';
import AppButton from '@/Components/AppButton.vue';

const props = defineProps({
    title: { type: String, required: true },
    // the page props to ask for again
    only: { type: Array, required: true },
    // Lower, above a page that is still of use without the figures.
    isLow: { type: Boolean, default: false },
});

const page = usePage();
const isTrying = ref(false);
const triedAt = ref(new Date());

const time = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

function tryAgain() {
    // Not reload(), which is always asynchronous: Inertia ignores the answer to such a request that Laradar has been
    // upgraded, so it would fail until somebody loads the page again. After this one, it does so itself.
    router.visit(page.url, {
        only: props.only,
        preserveState: true,
        preserveScroll: true,
        replace: true,
        onStart: () => (isTrying.value = true),
        onFinish: () => {
            isTrying.value = false;
            triedAt.value = new Date();
        },
    });
}
</script>

<template>
    <section
        class="flex flex-col items-center justify-center rounded-lg border border-line bg-surface text-center"
        :class="isLow ? 'gap-3 py-6' : 'h-140 gap-4'"
        role="alert"
    >
        <span v-if="!isLow" class="flex size-14 items-center justify-center rounded-full bg-warning-surface">
            <TriangleAlert class="size-7 text-warning" :stroke-width="1.8" aria-hidden="true" />
        </span>
        <h2 class="text-lg font-semibold">{{ title }}</h2>
        <p class="w-130 text-[13px] text-ink-muted"><slot /></p>
        <AppButton :disabled="isTrying" @click="tryAgain">Try again</AppButton>
        <p class="text-xs text-ink-faint">
            Last tried at <time :datetime="triedAt.toISOString()">{{ time.format(triedAt) }}</time>
        </p>
    </section>
</template>
