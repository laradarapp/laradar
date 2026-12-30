<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppInput from '@/Components/Form/AppInput.vue';

const props = defineProps({
    // { name, email }
    profile: { type: Object, required: true },
});

const details = useForm({ ...props.profile, password: '' });
// Addresses are stored in lower case. The server decides again whether it needs the password.
const changesEmail = computed(() => details.email.trim().toLowerCase() !== props.profile.email);

function saveDetails() {
    details.put('/profile', { preserveScroll: true, onFinish: () => details.reset('password') });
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
</template>
