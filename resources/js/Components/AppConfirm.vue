<script setup>
import { onMounted, useId, useTemplateRef, watch } from 'vue';
import AppButton from '@/Components/AppButton.vue';

const props = defineProps({
    open: { type: Boolean, required: true },
    title: { type: String, required: true },
    // what the button that confirms says
    action: { type: String, required: true },
    danger: { type: Boolean, default: false },
});

// `close` also comes after Escape. Set `open` to false for either.
const emit = defineEmits(['confirm', 'close']);

const dialog = useTemplateRef('dialog');
const id = useId();

function follow() {
    if (props.open) {
        dialog.value.showModal();
    } else {
        dialog.value.close();
    }
}

onMounted(() => props.open && follow());
watch(() => props.open, follow, { flush: 'post' });
</script>

<template>
    <dialog
        ref="dialog"
        :aria-labelledby="id"
        :aria-describedby="`${id}-text`"
        class="m-auto w-120 rounded-lg border border-line bg-surface p-4 text-ink shadow-lg backdrop:bg-black/50"
        @close="emit('close')"
    >
        <div class="flex flex-col gap-4">
            <div class="flex flex-col gap-1.5">
                <h2 :id="id" class="text-sm font-semibold">{{ title }}</h2>
                <div :id="`${id}-text`" class="text-[13px] text-ink-muted"><slot /></div>
            </div>
            <div class="flex gap-3">
                <AppButton :variant="danger ? 'danger' : 'primary'" @click="emit('confirm')">{{ action }}</AppButton>
                <AppButton variant="secondary" autofocus @click="emit('close')">Cancel</AppButton>
            </div>
        </div>
    </dialog>
</template>
