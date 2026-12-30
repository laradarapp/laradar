<script setup>
import { onBeforeUnmount, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { X } from '@lucide/vue';

const SHOWN_FOR = 10_000;

const notice = ref(null);
let timer;

function show(flash) {
    if (flash?.notice) {
        notice.value = flash.notice;
        clearTimeout(timer);
        timer = setTimeout(close, SHOWN_FOR);
    }
}

function close() {
    clearTimeout(timer);
    notice.value = null;
}

// The event, not page.flash, which also changes when the page asks for its figures. It has already passed when the
// layout opens together with the page.
show(usePage().flash);
const stop = router.on('flash', ({ detail }) => show(detail.flash));

onBeforeUnmount(() => {
    stop();
    clearTimeout(timer);
});
</script>

<template>
    <!-- Always there, because a screen reader only announces what changes inside it. -->
    <div role="status" class="fixed right-5 bottom-5 z-20">
        <div
            v-if="notice"
            class="flex max-w-120 items-start gap-3 rounded-lg border border-line bg-surface px-4 py-3 text-[13px] text-ink shadow-lg"
        >
            <p>{{ notice }}</p>
            <button type="button" class="mt-0.5 text-ink-muted hover:text-ink" aria-label="Close" @click="close">
                <X class="size-3.5" :stroke-width="1.8" aria-hidden="true" />
            </button>
        </div>
    </div>
</template>
