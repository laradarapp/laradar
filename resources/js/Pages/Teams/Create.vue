<script setup>
import { useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppInput from '@/Components/Form/AppInput.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';

defineProps({
    // null for a user without a team, who has nowhere to go back to
    team: { type: Object, default: null },
});

const form = useForm({ name: '' });
</script>

<template>
    <AppPageHeader title="Create a team" subtitle="Each team has its own environments and members." />

    <AppCard
        title="New team"
        description="You will be its owner. Once it exists, invite other people from its Members page."
    >
        <form class="flex flex-col gap-4" @submit.prevent="form.post('/teams')">
            <div class="w-90">
                <AppInput v-model="form.name" label="Team name" maxlength="255" required autofocus :error="form.errors.name" />
            </div>
            <div class="flex gap-3">
                <AppButton type="submit" :disabled="form.processing">Create team</AppButton>
                <AppButton v-if="team" variant="secondary" href="/">Cancel</AppButton>
            </div>
        </form>
    </AppCard>
</template>
