<script setup>
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { TriangleAlert } from '@lucide/vue';
import AppButton from '@/Components/AppButton.vue';

defineProps({
    // whose data it is, such as "Request"
    noun: { type: String, required: true },
});

const isTrying = ref(false);
const triedAt = ref(new Date());

const time = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', second: '2-digit' });

function tryAgain() {
    router.reload({
        only: ['period', 'summary', 'chart', 'table', 'query'],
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
        class="flex h-140 flex-col items-center justify-center gap-4 rounded-lg border border-line bg-surface text-center"
        role="alert"
    >
        <span class="flex size-14 items-center justify-center rounded-full bg-warning-surface">
            <TriangleAlert class="size-7 text-warning" :stroke-width="1.8" aria-hidden="true" />
        </span>
        <h2 class="text-lg font-semibold">{{ noun }} data is unavailable</h2>
        <p class="w-130 text-[13px] text-ink-muted">
            Laradar cannot reach its event storage, so there are no figures to show for this page. Your apps are not affected:
            new events are still being accepted and are held on disk until storage is back.
        </p>
        <AppButton :disabled="isTrying" @click="tryAgain">Try again</AppButton>
        <p class="text-xs text-ink-faint">
            Last tried at <time :datetime="triedAt.toISOString()">{{ time.format(triedAt) }}</time>
        </p>
    </section>
</template>
