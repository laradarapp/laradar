<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppSignedOutCard from '@/Components/AppSignedOutCard.vue';
import AppInput from '@/Components/Form/AppInput.vue';

defineOptions({ layout: false });

const form = useForm({ email: '', password: '' });
</script>

<template>
    <AppSignedOutCard title="Log in" description="Use the email address you were invited with.">
        <form class="flex flex-col gap-5" @submit.prevent="form.post('/login', { onError: () => form.reset('password') })">
            <AppInput
                v-model="form.email"
                label="Email address"
                type="email"
                autocomplete="username"
                required
                autofocus
                :error="form.errors.email"
            />
            <AppInput
                v-model="form.password"
                label="Password"
                type="password"
                autocomplete="current-password"
                required
                :error="form.errors.password"
            />
            <AppButton type="submit" class="h-[38px]!" :disabled="form.processing">Log in</AppButton>
        </form>
        <template #below>
            <Link href="/forgot-password" class="hover:underline">Forgot your password?</Link>
        </template>
    </AppSignedOutCard>
</template>
