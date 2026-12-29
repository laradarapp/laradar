<script setup>
import { ref } from 'vue';
import { Copy, Eye, EyeOff } from 'lucide-vue-next';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';

const props = defineProps({
    environment: { type: Object, required: true },
    token: { type: String, required: true },
});

const isShown = ref(false);
const isCopied = ref(false);

async function copy() {
    try {
        await navigator.clipboard.writeText(props.token);
        isCopied.value = true;
        setTimeout(() => (isCopied.value = false), 2000);
    } catch {
        // Browsers offer the clipboard over HTTPS only. Show the token, so it can be selected.
        isShown.value = true;
    }
}
</script>

<template>
    <AppPageHeader title="Settings" :subtitle="`${environment.name}, ${environment.classification}`" />

    <AppCard title="Ingest token" description="The watcher sends this with every batch.">
        <div class="flex items-center gap-2">
            <code class="flex h-9 w-[440px] items-center rounded-md border border-line bg-sunken px-3 font-mono text-[13px]">
                {{ isShown ? token : `${token.slice(0, 8)}${'•'.repeat(28)}${token.slice(-4)}` }}
            </code>
            <AppButton variant="secondary" :icon="isShown ? EyeOff : Eye" @click="isShown = !isShown">
                {{ isShown ? 'Hide' : 'Show' }}
            </AppButton>
            <AppButton variant="secondary" :icon="Copy" @click="copy">
                <span aria-live="polite">{{ isCopied ? 'Copied' : 'Copy' }}</span>
            </AppButton>
        </div>
    </AppCard>
</template>
