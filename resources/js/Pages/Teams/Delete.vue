<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppRemovalList from '@/Components/AppRemovalList.vue';
import AppInput from '@/Components/Form/AppInput.vue';
import { formatNumberOf } from '@/composables/formatCount.js';

const props = defineProps({
    team: { type: Object, required: true },
    environments: { type: Array, required: true },
    // how many
    members: { type: Number, required: true },
    invitations: { type: Number, required: true },
});

const form = useForm({ password: '' });

const rows = computed(() => {
    const { environments, members, invitations } = props;
    const names = environments.map(({ name, classification }) => `${name} ${classification}`);
    const people = [formatNumberOf(members, ['member', 'members'])];

    if (invitations > 0) {
        people.push(formatNumberOf(invitations, ['invitation', 'invitations']));
    }

    return [
        ...(environments.length === 0
            ? []
            : [
                  {
                      label: formatNumberOf(environments.length, ['environment', 'environments']),
                      text: `${new Intl.ListFormat('en-GB').format(names)}. ${environments.length === 1 ? 'Its ingest token stops' : 'Their ingest tokens stop'} working straight away.`,
                  },
                  {
                      label: 'Stored events',
                      text: 'Out of reach straight away. Removing them from storage can take up to 90 days.',
                  },
              ]),
        {
            label: people.join(', '),
            text: `Members lose access to this team${invitations > 0 ? ' and pending invitations stop working' : ''}. Accounts and other teams are not affected.`,
        },
    ];
});
</script>

<template>
    <AppPageHeader :title="`Delete ${team.name}`" subtitle="Only an owner can delete a team." />

    <AppCard title="This cannot be undone" description="Deleting the team removes all of the following, for every member.">
        <AppRemovalList :rows="rows" />
        <form class="flex flex-col gap-4" @submit.prevent="form.delete(`/teams/${team.id}`, { onError: () => form.reset() })">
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
                <AppButton type="submit" variant="danger" :disabled="form.processing">Delete team</AppButton>
                <AppButton variant="secondary" :href="`/teams/${team.id}/members`">Cancel</AppButton>
            </div>
        </form>
    </AppCard>
</template>
