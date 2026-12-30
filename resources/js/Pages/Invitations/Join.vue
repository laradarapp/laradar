<script setup>
import { computed, ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppSignedOutCard from '@/Components/AppSignedOutCard.vue';
import { describeInvitation } from './describeInvitation.js';

defineOptions({ layout: false });

const props = defineProps({
    token: { type: String, required: true },
    // { team, email, role, invited_by }
    invitation: { type: Object, required: true },
    // Whether the user is logged in with the invited address. The server decides again.
    is_yours: { type: Boolean, required: true },
});

const page = usePage();
const description = computed(() => {
    const invited = describeInvitation(props.invitation);

    return props.is_yours
        ? `${invited} You are logged in as ${page.props.user.name}.`
        : `${invited} You are logged in with another address. Log out, then open the link again.`;
});

const isBusy = ref(false);

function send(url) {
    router.post(url, {}, { onStart: () => (isBusy.value = true), onFinish: () => (isBusy.value = false) });
}
</script>

<template>
    <AppSignedOutCard :title="`Join ${invitation.team}`" :description="description">
        <AppButton v-if="is_yours" class="h-[38px]!" :disabled="isBusy" @click="send(`/invitations/${token}/membership`)">
            Join
        </AppButton>
        <AppButton v-else class="h-[38px]!" :disabled="isBusy" @click="send('/logout')">Log out</AppButton>
        <template #below>
            <Link href="/" class="hover:underline">Go to Laradar</Link>
        </template>
    </AppSignedOutCard>
</template>
