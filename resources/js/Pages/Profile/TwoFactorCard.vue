<script setup>
import { computed, ref, useTemplateRef, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Copy } from '@lucide/vue';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppCodeInput from '@/Components/Form/AppCodeInput.vue';
import AppInput from '@/Components/Form/AppInput.vue';
import { formatDate } from '@/composables/formatTime.js';
import { useCopy } from '@/composables/useCopy.js';

const props = defineProps({
    // { since, recovery_codes_left, recovery_codes_total }, or null while it is off
    twoFactor: { type: [Object, null], required: true },
});

// Everything that asks for the password first.
const actions = {
    start: { label: 'Turn on', method: 'post', url: '/profile/two-factor' },
    renew: {
        label: 'Make new codes',
        method: 'post',
        url: '/profile/recovery-codes',
        explanation: 'The codes you have now stop working.',
    },
    turnOff: {
        label: 'Turn off',
        method: 'delete',
        url: '/profile/two-factor',
        danger: true,
        explanation: 'Your password alone will be enough to log in.',
    },
};
const asking = ref(null);
const action = computed(() => actions[asking.value]);
const password = useForm({ password: '' });

// These reach the page once, so they are kept here: a wrong code must not lose them. After a reload one starts again.
const setup = ref(null);
const codes = ref(null);
const confirmation = useForm({ code: '' });

function keep(flash) {
    setup.value = flash.two_factor_setup ?? null;
    codes.value = flash.recovery_codes ?? null;
}

function ask(name) {
    password.clearErrors();
    password.reset();
    codes.value = null;
    asking.value = name;
}

function run() {
    password[action.value.method](action.value.url, {
        preserveScroll: true,
        onFlash: keep,
        onSuccess: () => (asking.value = null),
        onFinish: () => password.reset(),
    });
}

function confirm() {
    confirmation.post('/profile/two-factor/confirmation', {
        preserveScroll: true,
        onFlash: keep,
        onFinish: () => confirmation.reset(),
    });
}

function cancelSetup() {
    setup.value = null;
    confirmation.clearErrors();
}

// A step takes the place of the one before, along with what had the focus. Those with a field give it the focus themselves.
const step = computed(() => (codes.value ? 'codes' : setup.value ? 'setup' : (asking.value ?? 'rest')));
const withoutField = useTemplateRef('without-field');
watch(step, () => withoutField.value?.focus(), { flush: 'post' });

const { isCopied, isRefused, copy } = useCopy();
const since = computed(() => formatDate(new Date(props.twoFactor.since)));
</script>

<template>
    <AppCard title="Two-factor login" description="A code from your authenticator app is asked for each time you log in.">
        <div v-if="codes" ref="without-field" class="flex flex-col gap-4" tabindex="-1" role="group" aria-label="Recovery codes">
            <p class="text-[13px]">
                Save these recovery codes somewhere safe now, because they are not shown again. Each logs you in once if you lose
                your phone.
            </p>
            <ul class="grid w-100 grid-cols-2 gap-y-2 rounded-md border border-line bg-page p-4 font-mono text-[13px]">
                <li v-for="code in codes" :key="code">{{ code }}</li>
            </ul>
            <div class="flex gap-3">
                <AppButton variant="secondary" :icon="Copy" @click="copy(codes.join('\n'))">
                    <span>{{ isCopied ? 'Copied' : 'Copy' }} <span class="sr-only">the recovery codes</span></span>
                </AppButton>
                <span class="sr-only" role="status">{{
                    isCopied ? 'The recovery codes are copied.' : isRefused ? 'Your browser cannot copy here. Select the codes instead.' : ''
                }}</span>
                <AppButton @click="codes = null">I have saved them</AppButton>
            </div>
        </div>

        <form v-else-if="setup" class="flex items-start gap-6" @submit.prevent="confirm">
            <!-- Always dark on white, or many apps could not read it. The server drew it. -->
            <div class="shrink-0 rounded-md border border-line bg-white p-1" role="img" aria-label="QR code" v-html="setup.qr_code" />
            <div class="flex flex-col gap-4">
                <p class="text-[13px]">
                    Scan the code with your authenticator app, or type this key into it:
                    <code class="mt-1.5 block font-mono text-ink-secondary">{{ setup.secret.match(/.{4}/g).join(' ') }}</code>
                </p>
                <div class="flex w-85 flex-col gap-3">
                    <p class="text-[13px]">Then type the six-digit code that the app shows.</p>
                    <AppCodeInput v-model="confirmation.code" required autofocus :error="confirmation.errors.code" />
                </div>
                <div class="flex gap-3">
                    <AppButton type="submit" :disabled="confirmation.processing">Verify and turn on</AppButton>
                    <AppButton variant="secondary" @click="cancelSetup">Cancel</AppButton>
                </div>
            </div>
        </form>

        <form v-else-if="action" class="flex flex-col gap-4" @submit.prevent="run">
            <p v-if="action.explanation" class="text-[13px]">{{ action.explanation }}</p>
            <div class="w-90">
                <AppInput
                    v-model="password.password"
                    label="Your password"
                    type="password"
                    placeholder="Enter your password to confirm"
                    autocomplete="current-password"
                    required
                    autofocus
                    :error="password.errors.password"
                />
            </div>
            <div class="flex gap-3">
                <AppButton type="submit" :variant="action.danger ? 'danger' : 'primary'" :disabled="password.processing">
                    {{ action.label }}
                </AppButton>
                <AppButton variant="secondary" @click="asking = null">Cancel</AppButton>
            </div>
        </form>

        <div v-else ref="without-field" tabindex="-1" class="flex min-h-[34px] items-center justify-between text-[13px]">
            <p v-if="twoFactor" class="flex items-center gap-2">
                <span class="size-1.5 rounded-full bg-ok" aria-hidden="true" />
                <span class="font-medium">On since {{ since }}</span>
                <span class="ml-1 text-ink-muted">
                    {{ twoFactor.recovery_codes_left }} of {{ twoFactor.recovery_codes_total }} recovery codes unused
                </span>
            </p>
            <p v-else class="flex items-center gap-2">
                <span class="size-1.5 rounded-full bg-warning" aria-hidden="true" />
                <span class="font-medium">Off</span>
            </p>
            <div class="flex gap-2">
                <template v-if="twoFactor">
                    <AppButton variant="secondary" @click="ask('renew')">New recovery codes</AppButton>
                    <AppButton variant="danger-outline" @click="ask('turnOff')">Turn off</AppButton>
                </template>
                <AppButton v-else @click="ask('start')">Turn on</AppButton>
            </div>
        </div>
    </AppCard>
</template>
