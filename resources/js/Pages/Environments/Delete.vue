<script setup>
import { useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppRemovalList from '@/Components/AppRemovalList.vue';
import AppInput from '@/Components/Form/AppInput.vue';

defineProps({
    environment: { type: Object, required: true },
});

const form = useForm({ password: '' });

const rows = [
    { label: 'Ingest token', text: 'Stops working straight away.' },
    {
        label: 'Stored events',
        text: 'Out of reach straight away. Removing them from storage can take up to 90 days.',
    },
];
</script>

<template>
    <AppPageHeader
        :title="`Delete ${environment.name}, ${environment.classification}`"
        subtitle="Only a team owner can delete an environment."
    />

    <AppCard title="This cannot be undone" description="Deleting the environment removes all of the following, for every member.">
        <AppRemovalList :rows="rows" />
        <form
            class="flex flex-col gap-4"
            @submit.prevent="form.delete(`/environments/${environment.uuid}`, { onError: () => form.reset() })"
        >
            <div class="w-90">
                <AppInput
                    v-model="form.password"
                    type="password"
                    label="Your password"
                    placeholder="Enter your password to confirm"
                    autocomplete="current-password"
                    required
                    :error="form.errors.password"
                />
            </div>
            <div class="flex gap-3">
                <AppButton type="submit" variant="danger" :disabled="form.processing">Delete environment</AppButton>
                <AppButton variant="secondary" :href="`/environments/${environment.uuid}/settings`">Cancel</AppButton>
            </div>
        </form>
    </AppCard>
</template>
