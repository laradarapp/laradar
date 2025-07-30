<template>
        <div class="space-y-2 text-sm text-gray-600">
        <p>Sampling reduces the number of events captured to manage your usage and is configured via the .env file. We recommend starting at 10% for request sampling and adjusting as needed.</p>
        <Code class="mb-6">NIGHTWATCH_REQUEST_SAMPLE_RATE=0.1</Code>
        <p>If you wish to exclude certain types of events, you can use one of the following options within your .env file</p>
        <Code class="mb-6">
            NIGHTWATCH_IGNORE_CACHE_EVENTS=true<br />NIGHTWATCH_IGNORE_MAIL=true<br />NIGHTWATCH_IGNORE_NOTIFICATIONS=true<br />NIGHTWATCH_IGNORE_OUTGOING_REQUESTS=true<br />NIGHTWATCH_IGNORE_QUERIES=true
        </Code>
        <p>Learn more about <a href="https://nightwatch.laravel.com/docs/agent/sampling" target="_blank" class="text-primary hover:text-secondary transition-all duration-300">additional sampling options</a></p>
    </div>
</template>

<script>
import Code from "@/Components/Code.vue";

export default {
    name: 'NightwatchSampling',
    components: {Code},
}
</script>
