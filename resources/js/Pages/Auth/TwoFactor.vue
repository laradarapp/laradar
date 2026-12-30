<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppSignedOutCard from '@/Components/AppSignedOutCard.vue';
import AppCodeInput from '@/Components/Form/AppCodeInput.vue';
import AppInput from '@/Components/Form/AppInput.vue';

defineOptions({ layout: false });

const form = useForm({ code: '', recovery_code: '' });
const usesRecoveryCode = ref(false);

function swap() {
    usesRecoveryCode.value = !usesRecoveryCode.value;
    form.reset();
    form.clearErrors();
}
</script>

<template>
    <AppSignedOutCard
        title="Enter your code"
        :description="
            usesRecoveryCode
                ? 'Type one of the recovery codes you saved when you turned on two-factor login. Each works once.'
                : 'Open your authenticator app and type the six-digit code for Laradar.'
        "
    >
        <form class="flex flex-col gap-5" @submit.prevent="form.post('/two-factor', { onError: () => form.reset() })">
            <AppInput
                v-if="usesRecoveryCode"
                key="recovery"
                v-model="form.recovery_code"
                label="Recovery code"
                autocomplete="off"
                autocapitalize="none"
                spellcheck="false"
                class="font-mono"
                required
                autofocus
                :error="form.errors.recovery_code"
            />
            <AppCodeInput v-else key="code" v-model="form.code" required autofocus :error="form.errors.code" />
            <AppButton type="submit" class="h-[38px]!" :disabled="form.processing">Verify</AppButton>
        </form>
        <template #below>
            <button type="button" class="hover:underline" @click="swap">
                {{ usesRecoveryCode ? 'Use a code from your app instead' : 'Use a recovery code instead' }}
            </button>
        </template>
    </AppSignedOutCard>
</template>
