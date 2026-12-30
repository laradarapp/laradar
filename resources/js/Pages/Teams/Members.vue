<script setup>
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppConfirm from '@/Components/AppConfirm.vue';
import AppPageHeader from '@/Components/AppPageHeader.vue';
import AppTable from '@/Components/AppTable.vue';
import AppSelect from '@/Components/Form/AppSelect.vue';
import { formatNumberOf } from '@/composables/formatCount.js';
import { formatDate } from '@/composables/formatTime.js';
import InvitationsCard from './InvitationsCard.vue';

const props = defineProps({
    team: { type: Object, required: true },
    members: { type: Array, required: true },
    // Whether the user is an owner. The server decides again for every change.
    can_manage: { type: Boolean, required: true },
    // for owners only
    invitations: { type: Array, default: null },
});

const roles = [
    { value: 'owner', label: 'Owner' },
    { value: 'member', label: 'Member' },
];

const columns = [
    { key: 'name', label: 'Member', class: 'w-[377px]' },
    { key: 'role', label: 'Role', class: 'w-[162px]', cell: 'text-ink-secondary' },
    { key: 'has_two_factor', label: 'Two-factor', class: 'w-[142px]', cell: 'text-ink-secondary' },
    {
        key: 'joined_at',
        label: 'Joined',
        cell: 'text-ink-secondary',
        format: (time) => (time === null ? '–' : formatDate(new Date(time))),
    },
    { key: 'actions', label: '', align: 'right' },
];

const page = usePage();
const error = computed(() => page.props.errors?.member);

// Makes the selects anew after a refusal, because the browser goes on showing what was chosen.
const refusals = ref(0);

function changeRole(member, role) {
    router.put(
        `/teams/${props.team.id}/members/${member.id}`,
        { role },
        { preserveScroll: true, onError: () => refusals.value++ },
    );
}

const isAsking = ref(false);
// Kept while the dialog closes, so that its text does not change on the way.
const leaving = ref(null);

function ask(member) {
    leaving.value = member;
    isAsking.value = true;
}

function remove() {
    const { id, is_you: isYou } = leaving.value;

    isAsking.value = false;
    router.delete(`/teams/${props.team.id}/${isYou ? 'membership' : `members/${id}`}`, { preserveScroll: true });
}
</script>

<template>
    <AppPageHeader title="Members" :subtitle="team.name">
        <AppButton v-if="can_manage" variant="danger-outline" :href="`/teams/${team.id}/delete`">Delete team</AppButton>
    </AppPageHeader>

    <AppTable :columns="columns" :rows="members" row-key="id" row-class="h-[57px]" empty="No members.">
        <template #heading>
            <div class="flex h-[46px] items-center justify-between px-5">
                <h2 class="text-sm font-semibold">{{ formatNumberOf(members.length, ['member', 'members']) }}</h2>
                <p class="text-xs text-ink-muted">Owners manage members. A team always keeps one owner.</p>
            </div>
            <p v-if="error" role="alert" class="px-5 pb-3.5 text-[13px] text-error">{{ error }}</p>
            <div class="border-b border-line" />
        </template>
        <template #name="{ row }">
            <span class="flex flex-col gap-0.5 leading-tight">
                <span class="font-medium">{{ row.name }}</span>
                <span class="text-xs text-ink-muted">{{ row.email }}</span>
            </span>
        </template>
        <template #role="{ row }">
            <div v-if="can_manage" :key="refusals" class="w-30">
                <AppSelect
                    :label="`Role of ${row.name}`"
                    hide-label
                    :options="roles"
                    :model-value="row.role"
                    @update:model-value="changeRole(row, $event)"
                />
            </div>
            <template v-else>{{ roles.find(({ value }) => value === row.role).label }}</template>
        </template>
        <template #has_two_factor="{ row }">
            <span class="flex items-center gap-2">
                <span class="size-1.5 rounded-full" :class="row.has_two_factor ? 'bg-ok' : 'bg-warning'" aria-hidden="true" />
                {{ row.has_two_factor ? 'On' : 'Off' }}
            </span>
        </template>
        <template #actions="{ row }">
            <button
                v-if="row.is_you || can_manage"
                type="button"
                class="font-medium text-error hover:underline"
                :aria-label="row.is_you ? 'Leave the team' : `Remove ${row.name}`"
                @click="ask(row)"
            >
                {{ row.is_you ? 'Leave' : 'Remove' }}
            </button>
        </template>
    </AppTable>

    <InvitationsCard v-if="invitations" :team="team" :invitations="invitations" :roles="roles" />

    <AppConfirm
        :open="isAsking"
        :title="leaving?.is_you ? `Leave ${team.name}?` : `Remove ${leaving?.name} from ${team.name}?`"
        :action="leaving?.is_you ? 'Leave team' : 'Remove'"
        danger
        @confirm="remove"
        @close="isAsking = false"
    >
        <template v-if="leaving?.is_you">
            You lose access to its environments straight away. An owner has to invite you to come back.
        </template>
        <template v-else>
            They lose access to its environments straight away, and keep their account. Ingest tokens they have seen work until
            somebody rotates them.
        </template>
    </AppConfirm>
</template>
