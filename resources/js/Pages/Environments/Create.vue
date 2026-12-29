<script setup>
import { useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/Form/AppInput.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';

defineProps({
    team: { type: Object, required: true },
});

const form = useForm({ name: '', classification: '' });
</script>

<template>
    <AppPageHeader title="Create an environment" subtitle="Each environment has its own events and ingest token." />

    <AppCard title="New environment" description="One deployment of one of your apps.">
        <form class="flex flex-col gap-4" @submit.prevent="form.post(`/teams/${team.id}/environments`)">
            <div class="flex gap-3">
                <div class="w-75">
                    <AppInput
                        v-model="form.name"
                        label="Application"
                        placeholder="Storefront"
                        maxlength="255"
                        required
                        autofocus
                        :error="form.errors.name"
                    />
                </div>
                <div class="w-55">
                    <AppInput
                        v-model="form.classification"
                        label="Environment"
                        placeholder="Production"
                        maxlength="255"
                        required
                        :error="form.errors.classification"
                    />
                </div>
            </div>
            <div class="flex gap-3">
                <AppButton type="submit" :disabled="form.processing">Create environment</AppButton>
                <AppButton variant="secondary" :href="`/teams/${team.id}/environments`">Cancel</AppButton>
            </div>
        </form>
    </AppCard>
</template>
