<template>
    <div class="space-y-2 text-sm text-gray-600">
        <p>Install the Nightwatch package</p>
        <Code class="mb-6">composer require laravel/nightwatch</Code>
        <p>Add the token and URL to your environment variables</p>
        <Code class="mb-6">
            NIGHTWATCH_TOKEN={{ token }}<br />NIGHTWATCH_URL={{ appUrl }}
        </Code>
        <p>Configure Nightwatch to capture logs</p>
        <Code>LOG_CHANNEL=nightwatch</Code>
    </div>
</template>

<script>
import Code from "@/Components/Code.vue";
import {usePage} from "@inertiajs/vue3";

export default {
    name: 'NightwatchInstallation',
    components: {Code},
    props: {
        token: String,
        class: String,
    },
    computed: {
        appUrl() {
            return usePage().props.app.url;
        }
    }
}
</script>
