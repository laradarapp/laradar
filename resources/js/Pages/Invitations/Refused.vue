<script setup>
import { Link } from '@inertiajs/vue3';
import AppSignedOutCard from '@/Components/AppSignedOutCard.vue';

defineOptions({ layout: false });
</script>

<template>
    <AppSignedOutCard
        title="This invitation does not work"
        description="Links work once and expire after seven days. Ask whoever invited you for a new one."
    >
        <template #below>
            <Link href="/" class="hover:underline">Go to Laradar</Link>
        </template>
    </AppSignedOutCard>
</template>
