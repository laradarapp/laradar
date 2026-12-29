<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useTemplateRef } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    name: { type: String, required: true },
});

const isOpen = ref(false);
const root = useTemplateRef('root');

const initials = computed(() =>
    props.name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => [...word][0].toUpperCase())
        .join(''),
);

function closeWhenOutside(event) {
    if (!root.value.contains(event.target)) {
        isOpen.value = false;
    }
}

onMounted(() => document.addEventListener('click', closeWhenOutside));
onBeforeUnmount(() => document.removeEventListener('click', closeWhenOutside));
</script>

<template>
    <div ref="root" class="relative" @keydown.esc="isOpen = false">
        <button
            type="button"
            class="flex size-7 items-center justify-center rounded-full bg-topbar-raised text-[11px] font-semibold text-topbar-ink"
            :aria-expanded="isOpen"
            :aria-label="`Account menu for ${name}`"
            @click="isOpen = !isOpen"
        >
            {{ initials }}
        </button>
        <div
            v-if="isOpen"
            class="absolute top-full right-0 z-10 mt-2 w-48 rounded-md border border-line bg-surface py-1 text-[13px] text-ink shadow-lg"
        >
            <p class="truncate px-3 py-1.5 text-ink-muted">{{ name }}</p>
            <Link href="/logout" method="post" as="button" class="w-full px-3 py-1.5 text-left hover:bg-nav-active">
                Log out
            </Link>
        </div>
    </div>
</template>
