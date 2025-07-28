<template>
    <div class="min-h-screen flex items-center justify-center bg-gray-50">
        <div class="flex items-center justify-center p-4">
            <div class="w-full max-w-lg">
                <div class="flex justify-center mb-8">
                    <Logo size="md" />
                </div>
                <div class="text-center mb-8">
                    <h1 class="text-4xl font-bold text-gray-900 mb-4">{{ title }}</h1>
                    <p class="text-gray-600 text-lg">{{ description }}</p>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>

<script>
import Logo from "@/Components/Logo.vue";

export default {
    name: "Layout",
    components: {Logo},
    props: {
        title: String,
        description: String,
    }
};
</script>
