<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppInput from '@/Components/Form/AppInput.vue';
import AppLogo from '@/Components/AppLogo.vue';

defineOptions({ layout: false });

const form = useForm({ email: '', password: '' });
</script>

<template>
    <Head title="Log in" />
    <main class="flex flex-col items-center gap-6 pt-[170px]">
        <AppLogo size="large" />

        <form
            class="flex w-100 flex-col gap-5 rounded-[10px] border border-line bg-surface p-[30px]"
            @submit.prevent="form.post('/login', { onError: () => form.reset('password') })"
        >
            <div class="flex flex-col gap-1.5">
                <h1 class="text-lg leading-tight font-semibold">Log in</h1>
                <p class="text-[13px] text-ink-muted">Use the email address you were invited with.</p>
            </div>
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
    </main>
</template>
