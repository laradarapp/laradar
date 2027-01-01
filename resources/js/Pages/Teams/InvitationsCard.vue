<script setup>
import { ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppTable from '@/Components/AppTable.vue';
import AppInput from '@/Components/Form/AppInput.vue';
import AppSelect from '@/Components/Form/AppSelect.vue';
import { formatUntil } from '@/composables/formatTime.js';
import { useCopy } from '@/composables/useCopy.js';

const props = defineProps({
    team: { type: Object, required: true },
    invitations: { type: Array, required: true },
    // { value, label }
    roles: { type: Array, required: true },
});

const columns = [
    { key: 'email', label: 'Email', class: 'w-[377px]', cell: 'font-medium' },
    { key: 'role', label: 'Role', class: 'w-[162px]', cell: 'text-ink-secondary' },
    { key: 'invited_by', label: 'Invited by', class: 'w-[142px]', cell: 'text-ink-secondary', format: (name) => name ?? '–' },
    { key: 'expires_at', label: 'Expires', cell: 'text-ink-secondary', format: (time) => formatUntil(new Date(time)) },
    { key: 'actions', label: 'Actions', hidesLabel: true, align: 'right' },
];

const form = useForm({ email: '', role: 'member' });

function invite() {
    form.post(`/teams/${props.team.id}/invitations`, { preserveScroll: true, onSuccess: () => form.reset() });
}

const { isCopied, isRefused, copy } = useCopy();
// The id of the invitation whose link was copied last, and of the one whose link the browser refused to copy.
const copied = ref(null);
const shown = ref(null);

async function copyLink({ id, link }) {
    const isDone = await copy(link);
    copied.value = isDone ? id : null;
    shown.value = isDone ? null : id;
}

function revoke({ id }) {
    router.delete(`/teams/${props.team.id}/invitations/${id}`, { preserveScroll: true });
}
</script>

<template>
    <AppTable
        :columns="columns"
        :rows="invitations"
        row-key="id"
        row-class="h-12"
        empty="No open invitations."
        :is-open="(id) => id === shown"
    >
        <template #heading>
            <div class="flex h-11 items-center justify-between px-4">
                <h2 class="text-sm font-semibold">Invitations</h2>
                <p class="text-xs text-ink-muted">Links work once and expire after seven days.</p>
            </div>
            <p class="sr-only" role="status">
                {{ isCopied ? 'The link is copied.' : isRefused ? 'Your browser cannot copy here. The link is shown below its row.' : '' }}
            </p>
            <form class="flex items-start gap-3 border-b border-line px-4 pb-4" @submit.prevent="invite">
                <div class="w-90">
                    <AppInput
                        v-model="form.email"
                        label="Email address"
                        type="email"
                        placeholder="name@company.com"
                        autocomplete="off"
                        maxlength="255"
                        required
                        :error="form.errors.email"
                    />
                </div>
                <div class="w-40">
                    <AppSelect v-model="form.role" label="Role" :options="roles" :error="form.errors.role" />
                </div>
                <!-- Level with the fields, below their labels. -->
                <AppButton type="submit" class="mt-[23px]" :disabled="form.processing">Send invitation</AppButton>
            </form>
        </template>
        <template #role="{ row }">{{ roles.find(({ value }) => value === row.role).label }}</template>
        <template #actions="{ row }">
            <span class="inline-flex gap-5 font-medium">
                <button
                    v-if="row.link"
                    type="button"
                    class="text-accent-ink hover:underline"
                    @click="copyLink(row)"
                >
                    {{ isCopied && copied === row.id ? 'Copied' : 'Copy link' }} <span class="sr-only">for {{ row.email }}</span>
                </button>
                <button
                    type="button"
                    class="text-error-ink hover:underline"
                    :aria-label="`Revoke the invitation of ${row.email}`"
                    @click="revoke(row)"
                >
                    Revoke
                </button>
            </span>
        </template>
        <template #detail="{ row }">
            <p class="px-4 pb-3 text-xs text-ink-secondary">
                Your browser cannot copy here. Select the link: <code class="font-mono break-all">{{ row.link }}</code>
            </p>
        </template>
    </AppTable>
</template>
