<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppSignedOutCard from '@/Components/AppSignedOutCard.vue';
import AppInput from '@/Components/Form/AppInput.vue';

defineOptions({ layout: false });

defineProps({
    is_mail_on: { type: Boolean, required: true },
});

const form = useForm({ email: '' });
</script>

<template>
    <AppSignedOutCard
        title="Reset your password"
        :description="
            is_mail_on
                ? 'Enter your email address. If it belongs to an account, we will email a link to choose a new password.'
                : 'This Laradar cannot send mail. Ask whoever runs it to give you a new password.'
        "
    >
        <form v-if="is_mail_on" class="flex flex-col gap-5" @submit.prevent="form.post('/forgot-password')">
            <AppInput
                v-model="form.email"
                label="Email address"
                type="email"
                autocomplete="username"
                required
                autofocus
                :error="form.errors.email"
            />
            <AppButton type="submit" class="h-[38px]!" :disabled="form.processing">Send reset link</AppButton>
        </form>
        <template #below>
            <Link href="/login" class="hover:underline">Back to log in</Link>
        </template>
    </AppSignedOutCard>
</template>
