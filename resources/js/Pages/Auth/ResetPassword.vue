<script setup>
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppSignedOutCard from '@/Components/AppSignedOutCard.vue';
import AppInput from '@/Components/Form/AppInput.vue';

defineOptions({ layout: false });

const props = defineProps({
    // Both from the link
    token: { type: String, required: true },
    email: { type: String, required: true },
});

const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
// No field can correct these.
const refusal = computed(() => form.errors.email ?? form.errors.token);

function save() {
    form.post('/reset-password', { onError: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <AppSignedOutCard title="Choose a new password" :description="`For ${email}.`">
        <form class="flex flex-col gap-5" @submit.prevent="save">
            <p v-if="refusal" role="alert" class="text-[13px] text-error-ink">{{ refusal }}</p>
            <AppInput
                v-model="form.password"
                label="New password"
                type="password"
                placeholder="At least 12 characters"
                autocomplete="new-password"
                required
                autofocus
                :error="form.errors.password"
            />
            <AppInput
                v-model="form.password_confirmation"
                label="Repeat new password"
                type="password"
                autocomplete="new-password"
                required
            />
            <AppButton type="submit" class="h-[38px]!" :disabled="form.processing">Save password</AppButton>
        </form>
        <template #below>
            <Link v-if="refusal" href="/forgot-password" class="hover:underline">Ask for a new link</Link>
            <Link v-else href="/login" class="hover:underline">Back to log in</Link>
        </template>
    </AppSignedOutCard>
</template>
