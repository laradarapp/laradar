<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Copy, Eye, EyeOff, RefreshCw } from '@lucide/vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppConfirm from '@/Components/AppConfirm.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppInput from '@/Components/Form/AppInput.vue';
import { formatDate } from '@/composables/formatTime.js';
import { useCopy } from '@/composables/useCopy.js';

const props = defineProps({
    environment: { type: Object, required: true },
    // Whether the user is an owner. The server decides again.
    can_delete: { type: Boolean, required: true },
    // null when it was stored under an APP_KEY that is lost
    token: { type: [String, null], required: true },
    // { at, by }, or null for a token that was never rotated. `by` is null once their account is gone.
    rotation: { type: [Object, null], required: true },
});

const names = useForm({ name: props.environment.name, classification: props.environment.classification });

const isShown = ref(false);
const { isCopied, copy } = useCopy();

async function copyToken() {
    isShown.value = !(await copy(props.token)) || isShown.value;
}

const isAsking = ref(false);

function rotate() {
    isAsking.value = false;
    router.post(`/environments/${props.environment.uuid}/token`, {}, { preserveScroll: true });
}

const lastRotated = computed(() => {
    const { at, by } = props.rotation;

    return `Last rotated ${formatDate(new Date(at))}${by === null ? '' : ` by ${by}`}.`;
});
</script>

<template>
    <AppPageHeader title="Settings" :subtitle="`${environment.name}, ${environment.classification}`" />

    <AppCard title="Environment" description="The names shown in the switcher and on the Environments page.">
        <form class="flex items-start gap-3" @submit.prevent="names.put(`/environments/${environment.uuid}`)">
            <div class="w-75">
                <AppInput v-model="names.name" label="Application" maxlength="255" required :error="names.errors.name" />
            </div>
            <div class="w-55">
                <AppInput
                    v-model="names.classification"
                    label="Environment"
                    maxlength="255"
                    required
                    :error="names.errors.classification"
                />
            </div>
            <!-- Level with the fields, below their labels. -->
            <AppButton type="submit" class="mt-[23px]" :disabled="names.processing">Save changes</AppButton>
        </form>
    </AppCard>

    <AppCard
        title="Ingest token"
        description="The watcher sends this with every batch. Rotating it stops the old token working straight away, so restart the watcher with the new token afterwards. It keeps its events until then."
    >
        <div class="flex items-center gap-2">
            <template v-if="token !== null">
                <code class="flex h-9 w-[430px] items-center rounded-md border border-line bg-sunken px-3 font-mono text-[13px]">
                    {{ isShown ? token : `${token.slice(0, 8)}${'•'.repeat(28)}${token.slice(-4)}` }}
                </code>
                <AppButton variant="secondary" :icon="isShown ? EyeOff : Eye" @click="isShown = !isShown">
                    {{ isShown ? 'Hide' : 'Show' }}
                </AppButton>
                <AppButton variant="secondary" :icon="Copy" @click="copyToken">
                    <span aria-live="polite">{{ isCopied ? 'Copied' : 'Copy' }}</span>
                </AppButton>
            </template>
            <p v-else class="flex-1 text-[13px]">This token can no longer be shown. Rotate it to get a new one.</p>
            <AppButton variant="secondary" :icon="RefreshCw" @click="isAsking = true">Rotate</AppButton>
        </div>
        <p v-if="rotation !== null" class="text-xs text-ink-muted">{{ lastRotated }}</p>
    </AppCard>

    <AppCard
        v-if="can_delete"
        title="Delete this environment"
        :description="`Removes ${environment.name}, ${environment.classification} and every event stored for it. This cannot be undone. Only team owners can do this, and it asks for your password.`"
    >
        <div class="flex">
            <AppButton variant="danger-outline" :href="`/environments/${environment.uuid}/delete`">Delete environment</AppButton>
        </div>
    </AppCard>

    <AppConfirm :open="isAsking" title="Rotate the ingest token?" action="Rotate token" @confirm="rotate" @close="isAsking = false">
        The old token stops working straight away. Restart the watcher with the new token afterwards. It keeps its events until
        then.
    </AppConfirm>
</template>
