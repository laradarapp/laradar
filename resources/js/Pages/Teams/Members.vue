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
    { key: 'actions', label: 'Actions', hidesLabel: true, align: 'right' },
];

const page = usePage();
const error = computed(() => page.props.errors?.member);

// { id, role } that a select shows until the change is made, refused or cancelled.
const chosen = ref(null);
const isChanging = ref(false);
// { member, role }, kept while the dialog closes, as `leaving` is.
const change = ref(null);

function choose(member, role) {
    chosen.value = { id: member.id, role };
    change.value = { member, role };
    isChanging.value = true;
}

// The dialog also says that it has closed after the change was confirmed.
function cancelChange() {
    if (isChanging.value) {
        isChanging.value = false;
        chosen.value = null;
    }
}

function changeRole() {
    const { member, role } = change.value;

    isChanging.value = false;
    router.put(
        `/teams/${props.team.id}/members/${member.id}`,
        { role },
        { preserveScroll: true, onFinish: () => (chosen.value = null) },
    );
}

const question = computed(() => {
    if (!change.value) {
        return '';
    }

    const { member, role } = change.value;

    if (role === 'owner') {
        return `Make ${member.name} an owner of ${props.team.name}?`;
    }

    return member.is_you ? `Stop being an owner of ${props.team.name}?` : `Make ${member.name} a member of ${props.team.name}?`;
});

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
            <div class="flex h-11 items-center justify-between px-4">
                <h2 class="text-sm font-semibold">{{ formatNumberOf(members.length, ['member', 'members']) }}</h2>
                <p class="text-xs text-ink-muted">Owners manage members. A team always keeps one owner.</p>
            </div>
            <p v-if="error" role="alert" class="px-4 pb-3.5 text-[13px] text-error-ink">{{ error }}</p>
            <div class="border-b border-line" />
        </template>
        <template #name="{ row }">
            <span class="flex flex-col gap-0.5 leading-tight">
                <span class="font-medium">{{ row.name }}</span>
                <span class="text-xs text-ink-muted">{{ row.email }}</span>
            </span>
        </template>
        <template #role="{ row }">
            <div v-if="can_manage" class="w-30">
                <AppSelect
                    :label="`Role of ${row.name}`"
                    hide-label
                    :options="roles"
                    :model-value="chosen?.id === row.id ? chosen.role : row.role"
                    @update:model-value="choose(row, $event)"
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
                class="font-medium text-error-ink hover:underline"
                :aria-label="row.is_you ? 'Leave the team' : `Remove ${row.name}`"
                @click="ask(row)"
            >
                {{ row.is_you ? 'Leave' : 'Remove' }}
            </button>
        </template>
    </AppTable>

    <InvitationsCard v-if="invitations" :team="team" :invitations="invitations" :roles="roles" />

    <AppConfirm
        :open="isChanging"
        :title="question"
        :action="change?.role === 'owner' ? 'Make owner' : 'Make member'"
        @confirm="changeRole"
        @close="cancelChange"
    >
        <template v-if="change?.role === 'owner'">
            Owners invite and remove people, change roles, and can delete the team and its environments.
        </template>
        <template v-else>
            Members cannot invite or remove people, change roles, or delete anything. Invitations that are still open and were sent
            by {{ change?.member.is_you ? 'you' : 'them' }} end.
        </template>
    </AppConfirm>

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
