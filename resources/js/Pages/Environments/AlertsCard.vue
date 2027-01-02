<script setup>
import { nextTick, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import AppButton from '@/Components/AppButton.vue';
import AppCard from '@/Components/AppCard.vue';
import AppCheckbox from '@/Components/Form/AppCheckbox.vue';
import AppInput from '@/Components/Form/AppInput.vue';

const props = defineProps({
    environment: { type: Object, required: true },
    // { is_subscribed, is_mail_on, includes_messages, rules: [{ trigger, is_on, threshold }] }
    alerts: { type: Object, required: true },
});

// What each trigger is called here, what its number counts, and how it is judged.
const words = {
    new_exception: {
        label: 'A new exception',
        unit: 'Times it occurred',
        description: 'A class and file not seen before. An environment learns for its first day, and says nothing about exceptions in it.',
    },
    failed_jobs: {
        label: 'Failed jobs',
        unit: 'Failures in an hour',
        description: 'All jobs together. An attempt that will be tried again is no failure.',
    },
    failed_task: {
        label: 'A failed scheduled task',
        unit: 'Failures in an hour',
        description: 'Each task for itself.',
    },
    server_errors: {
        label: '5xx responses',
        unit: 'Percent in an hour',
        description: 'The share of all requests, in an hour with at least 100 of them.',
    },
    no_events: {
        label: 'No events',
        unit: 'Hours of silence',
        description: 'Nothing arrives from the app. Not while this server itself is behind.',
    },
};

const url = `/environments/${props.environment.uuid}`;
const isSubscribed = ref(props.alerts.is_subscribed);

// Saved at once, because it concerns nobody else.
function subscribe(isOn) {
    router.put(
        `${url}/alert-subscription`,
        { is_on: isOn },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: async ({ interrupted }) => {
                // Shows what is stored, also after a failure. After a second click the next visit does that.
                if (!interrupted) {
                    await nextTick();
                    isSubscribed.value = props.alerts.is_subscribed;
                }
            },
        },
    );
}

const form = useForm({
    rules: Object.fromEntries(props.alerts.rules.map((rule) => [rule.trigger, { is_on: rule.is_on, threshold: String(rule.threshold) }])),
    includes_messages: props.alerts.includes_messages,
});

const save = () => form.put(`${url}/alerts`, { preserveScroll: true });
</script>

<template>
    <AppCard id="alerts" title="Alerts" description="Laradar looks for these problems every minute and tells those who asked for it.">
        <AppCheckbox
            v-model="isSubscribed"
            label="Send me alerts of this environment"
            :description="
                alerts.is_mail_on
                    ? 'By mail to your own address. Everybody in the team chooses for themselves.'
                    : 'Nothing is sent until mail is set up on this server. Your choice is kept until then.'
            "
            @update:model-value="subscribe"
        />

        <form class="flex flex-col gap-4 border-t border-line pt-4" @submit.prevent="save">
            <h3 class="text-[13px] font-semibold">What counts as a problem, for everybody</h3>
            <div v-for="(rule, trigger) in form.rules" :key="trigger" class="flex items-start justify-between gap-6">
                <AppCheckbox
                    v-model="rule.is_on"
                    :label="words[trigger].label"
                    :description="words[trigger].description"
                    :error="form.errors[`rules.${trigger}.is_on`]"
                />
                <div class="w-45 shrink-0">
                    <AppInput
                        v-model="rule.threshold"
                        :label="words[trigger].unit"
                        :aria-label="`${words[trigger].label}: ${words[trigger].unit}`"
                        inputmode="numeric"
                        maxlength="7"
                        required
                        :error="form.errors[`rules.${trigger}.threshold`]"
                    />
                </div>
            </div>
            <AppCheckbox
                v-model="form.includes_messages"
                label="Include the message of an exception"
                description="It can hold data of your customers, and then leaves this server with each mail."
                :error="form.errors.includes_messages"
            />
            <div>
                <AppButton type="submit" :disabled="form.processing">Save changes</AppButton>
            </div>
        </form>
    </AppCard>
</template>
