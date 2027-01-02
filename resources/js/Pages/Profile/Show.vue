<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppInput from '@/Components/Form/AppInput.vue';
import { formatNumberOf } from '@/composables/formatCount.js';
import TwoFactorCard from './TwoFactorCard.vue';

const props = defineProps({
    // { name, email }
    profile: { type: Object, required: true },
    // see TwoFactorCard
    two_factor: { type: [Object, null], required: true },
    // { environments: for how many the user gets alerts, is_mail_on }
    alerts: { type: Object, required: true },
});

const details = useForm({ ...props.profile, password: '' });
// Addresses are stored in lower case. The server decides again whether it needs the password.
const changesEmail = computed(() => details.email.trim().toLowerCase() !== props.profile.email);

function saveDetails() {
    details.put('/profile', { preserveScroll: true, onFinish: () => details.reset('password') });
}

const password = useForm({ current_password: '', password: '', password_confirmation: '' });

function changePassword() {
    password.put('/profile/password', { preserveScroll: true, onFinish: () => password.reset() });
}
const isSwitchingOff = ref(false);

function switchOffAlerts() {
    router.delete('/profile/alert-subscriptions', {
        preserveScroll: true,
        onStart: () => (isSwitchingOff.value = true),
        onFinish: () => (isSwitchingOff.value = false),
    });
}
</script>

<template>
    <AppPageHeader title="Profile" :subtitle="profile.email" />

    <AppCard
        title="Your details"
        description="Your name is shown to the rest of your teams. Your email address is what you log in with."
    >
        <form class="flex flex-col gap-4" @submit.prevent="saveDetails">
            <div class="flex items-start gap-3">
                <div class="w-70">
                    <AppInput
                        v-model="details.name"
                        label="Name"
                        autocomplete="name"
                        maxlength="255"
                        required
                        :error="details.errors.name"
                    />
                </div>
                <div class="w-70">
                    <AppInput
                        v-model="details.email"
                        label="Email address"
                        type="email"
                        autocomplete="email"
                        maxlength="255"
                        required
                        :error="details.errors.email"
                    />
                </div>
                <!-- Level with the fields, below their labels. -->
                <AppButton type="submit" class="mt-[23px]" :disabled="details.processing">Save changes</AppButton>
            </div>
            <div v-if="changesEmail" class="w-70">
                <AppInput
                    v-model="details.password"
                    label="Your password"
                    type="password"
                    placeholder="Needed to change your address"
                    autocomplete="current-password"
                    required
                    :error="details.errors.password"
                />
            </div>
        </form>
    </AppCard>

    <AppCard title="Password" description="Changing it logs you out everywhere else.">
        <form class="flex items-start gap-3" @submit.prevent="changePassword">
            <div class="w-50">
                <AppInput
                    v-model="password.current_password"
                    label="Current password"
                    type="password"
                    autocomplete="current-password"
                    required
                    :error="password.errors.current_password"
                />
            </div>
            <div class="w-50">
                <AppInput
                    v-model="password.password"
                    label="New password"
                    type="password"
                    placeholder="At least 12 characters"
                    autocomplete="new-password"
                    required
                    :error="password.errors.password"
                />
            </div>
            <div class="w-50">
                <AppInput
                    v-model="password.password_confirmation"
                    label="Repeat new password"
                    type="password"
                    autocomplete="new-password"
                    required
                />
            </div>
            <AppButton type="submit" class="mt-[23px]" :disabled="password.processing">Change</AppButton>
        </form>
    </AppCard>

    <TwoFactorCard :two-factor="two_factor" />

    <AppCard title="Alerts" description="You switch them on in the settings of each environment, for yourself alone.">
        <p class="text-[13px]">
            <template v-if="alerts.environments === 0">You get no alerts.</template>
            <template v-else>You get the alerts of {{ formatNumberOf(alerts.environments, ['environment', 'environments']) }} by mail.</template>
            <template v-if="alerts.environments > 0 && !alerts.is_mail_on"> Nothing is sent until mail is set up on this server.</template>
        </p>
        <div v-if="alerts.environments > 0">
            <AppButton variant="secondary" :disabled="isSwitchingOff" @click="switchOffAlerts">Switch off all my alerts</AppButton>
        </div>
    </AppCard>
</template>
