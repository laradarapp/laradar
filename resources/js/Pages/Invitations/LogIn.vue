<script setup>
import { computed } from 'vue';
import { Link, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppSignedOutCard from '@/Components/AppSignedOutCard.vue';
import AppInput from '@/Components/Form/AppInput.vue';
import { describeInvitation } from './describeInvitation.js';

defineOptions({ layout: false });

const props = defineProps({
    token: { type: String, required: true },
    // { team, email, role, invited_by }
    invitation: { type: Object, required: true },
});

const form = useForm({ password: '' });
// The address cannot be changed here, so what is wrong with the two belongs below the password.
const error = computed(() => form.errors.password ?? form.errors.email);
</script>

<template>
    <AppSignedOutCard
        :title="`Join ${invitation.team}`"
        :description="`${describeInvitation(invitation)} You already have a Laradar account, so log in to accept.`"
    >
        <form
            class="flex flex-col gap-5"
            @submit.prevent="form.post(`/invitations/${props.token}/login`, { onError: () => form.reset() })"
        >
            <AppInput
                :model-value="invitation.email"
                label="Email address"
                type="email"
                autocomplete="username"
                readonly
                class="text-ink-muted"
            />
            <AppInput
                v-model="form.password"
                label="Password"
                type="password"
                autocomplete="current-password"
                required
                autofocus
                :error="error"
            />
            <AppButton type="submit" class="h-[38px]!" :disabled="form.processing">Log in and join</AppButton>
        </form>
        <template #below>
            <Link href="/forgot-password" class="hover:underline">Forgot your password?</Link>
        </template>
    </AppSignedOutCard>
</template>
