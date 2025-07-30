<template>
    <div class="space-y-2 text-sm text-gray-600">
        <p>Run the Nightwatch Agent</p>
        <Code>php artisan nightwatch:agent</Code>
    </div>
</template>

<script>
import Code from "@/Components/Code.vue";

export default {
    name: 'NightwatchAgent',
    components: {Code},
}
</script>
