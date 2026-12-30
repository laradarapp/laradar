<script setup>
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

const form = useForm({ name: '', password: '', password_confirmation: '' });

function create() {
    form.post(`/invitations/${props.token}/account`, { onError: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <AppSignedOutCard
        :title="`Join ${invitation.team}`"
        :description="`${describeInvitation(invitation)} Choose a name and password to finish.`"
    >
        <form class="flex flex-col gap-5" @submit.prevent="create">
            <AppInput
                v-model="form.name"
                label="Your name"
                autocomplete="name"
                maxlength="255"
                required
                autofocus
                :error="form.errors.name"
            />
            <AppInput
                v-model="form.password"
                label="Password"
                type="password"
                placeholder="At least 12 characters"
                autocomplete="new-password"
                required
                :error="form.errors.password"
            />
            <AppInput
                v-model="form.password_confirmation"
                label="Repeat password"
                type="password"
                autocomplete="new-password"
                required
            />
            <AppButton type="submit" class="h-[38px]!" :disabled="form.processing">Create account</AppButton>
        </form>
        <template #below>
            <Link href="/login" class="hover:underline">Already have an account? Log in</Link>
        </template>
    </AppSignedOutCard>
</template>
