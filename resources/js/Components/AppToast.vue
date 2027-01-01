<script setup>
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { X } from '@lucide/vue';

const SHOWN_FOR = 10_000;

const notice = ref(null);
// What keeps it open: the pointer above it, or the focus inside it.
const holds = new Set();
let timer;
let startedAt;
let left;

function run() {
    clearTimeout(timer);

    if (holds.size === 0) {
        startedAt = Date.now();
        timer = setTimeout(close, left);
    }
}

function hold(reason) {
    if (holds.size === 0) {
        clearTimeout(timer);
        left -= Date.now() - startedAt;
    }

    holds.add(reason);
}

function release(reason) {
    if (holds.delete(reason)) {
        run();
    }
}

function show(flash) {
    if (flash?.notice) {
        notice.value = flash.notice;
        left = SHOWN_FOR;
        run();
    }
}

function close() {
    clearTimeout(timer);
    // What goes away does not say that the pointer has left it.
    holds.clear();
    notice.value = null;
}

// The event, not page.flash, which also changes when the page asks for its figures. It has already passed when the layout opens
// together with the page. That notice comes a moment later than the element around it, or it would not be read aloud.
const { flash } = usePage();
onMounted(async () => {
    await nextTick();
    show(flash);
});
const stop = router.on('flash', ({ detail }) => show(detail.flash));

onBeforeUnmount(() => {
    stop();
    clearTimeout(timer);
});
</script>

<template>
    <!-- Always there, because a screen reader only announces what changes inside it. -->
    <div role="status" class="fixed right-6 bottom-6 z-20">
        <div
            v-if="notice"
            class="flex max-w-120 items-start gap-3 rounded-lg border border-line bg-surface px-4 py-3 text-[13px] text-ink shadow-lg"
            @mouseenter="hold('pointer')"
            @mouseleave="release('pointer')"
            @focusin="hold('focus')"
            @focusout="release('focus')"
        >
            <p>{{ notice }}</p>
            <button type="button" class="mt-0.5 text-ink-muted hover:text-ink" aria-label="Close" @click="close">
                <X class="size-3.5" :stroke-width="1.8" aria-hidden="true" />
            </button>
        </div>
    </div>
</template>
