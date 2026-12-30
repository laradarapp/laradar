<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { Copy, Eye, EyeOff, RefreshCw } from '@lucide/vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppConfirm from '@/Components/AppConfirm.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppInput from '@/Components/Form/AppInput.vue';
import { formatAgo, formatDate } from '@/composables/formatTime.js';
import { useCopy } from '@/composables/useCopy.js';

const props = defineProps({
    environment: { type: Object, required: true },
    // Whether the user is an owner. The server decides again.
    can_delete: { type: Boolean, required: true },
    // null when it was stored under an APP_KEY that is lost
    token: { type: [String, null], required: true },
    // { at, by }, or null for a token that was never rotated. `by` is null once their account is gone.
    rotation: { type: [Object, null], required: true },
    // where the watcher sends to
    server_url: { type: String, required: true },
    // { last_event_at }, which arrives after the page. null when ClickHouse is unavailable.
    receiving: { type: [Object, null], default: undefined },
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
    if (props.rotation === null) {
        return null;
    }

    const { at, by } = props.rotation;

    return `Last rotated ${formatDate(new Date(at))}${by === null ? '' : ` by ${by}`}.`;
});

const lastBatch = computed(() => {
    const at = props.receiving?.last_event_at;

    return at ? `Last batch received ${formatAgo(new Date(at)).toLowerCase()}.` : null;
});

// What the watcher needs, on one line.
const settingsWith = (token) =>
    `LARADAR_URL=${props.server_url} LARADAR_TOKEN=${token} LARADAR_SPOOL=/path/to/your/app/storage/laradar`;

const isLineShown = ref(false);
const { isCopied: isLineCopied, copy: copyText } = useCopy();
const line = computed(() => {
    if (props.token === null) {
        return settingsWith('…');
    }

    return settingsWith(isLineShown.value ? props.token : `${props.token.slice(0, 8)}…${props.token.slice(-4)}`);
});

async function copyLine() {
    isLineShown.value = !(await copyText(settingsWith(props.token)));
}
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
        <p v-if="lastRotated || lastBatch" class="text-xs text-ink-muted">{{ lastRotated }} {{ lastBatch }}</p>
    </AppCard>

    <AppCard id="connect" title="Connect an app" description="Three steps on the host that runs this environment.">
        <p v-if="receiving" class="text-[13px] font-medium">{{ lastBatch ?? 'No batch received yet.' }}</p>
        <ol class="flex flex-col gap-4 text-[13px] leading-[1.3]">
            <li class="flex gap-3">
                <span class="w-4 font-semibold text-accent-ink" aria-hidden="true">1</span>
                <div class="flex flex-col gap-1">
                    <p>Add the package to your app and switch it on.</p>
                    <code class="font-mono text-xs text-ink-muted">composer require laradarapp/laradar-beacon</code>
                    <code class="font-mono text-xs text-ink-muted">LARADAR_ENABLED=true</code>
                </div>
            </li>
            <li class="flex gap-3">
                <span class="w-4 font-semibold text-accent-ink" aria-hidden="true">2</span>
                <div class="flex min-w-0 flex-1 flex-col gap-1">
                    <p>Give the watcher this server and token, and the folder where your app keeps its events.</p>
                    <code class="font-mono text-xs wrap-anywhere text-ink-muted">{{ line }}</code>
                </div>
                <AppButton v-if="token !== null" variant="secondary" size="small" :icon="Copy" @click="copyLine">
                    <span aria-live="polite">{{ isLineCopied ? 'Copied' : 'Copy' }}</span>
                </AppButton>
            </li>
            <li class="flex gap-3">
                <span class="w-4 font-semibold text-accent-ink" aria-hidden="true">3</span>
                <div class="flex flex-col gap-1">
                    <p>Check the connection from the app host.</p>
                    <code class="font-mono text-xs text-ink-muted">laradar-watcher check</code>
                </div>
            </li>
        </ol>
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
