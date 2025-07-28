<template>
    <div class="space-y-4">
        <div class="flex gap-5">
            <div class="flex flex-col gap-5">
                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-primary text-white text-lg font-semi-bold">
                    {{ step }}
                </div>
                <div class="flex-1 flex flex-col items-center">
                    <div class="w-px h-full border-l border-l-gray-300"></div>
                </div>
            </div>
            <div class="flex flex-col gap-4">
                <div>
                    <h3 class="font-medium leading-none mb-2">{{ title }}</h3>
                    <p v-if="description" class="text-sm text-gray-500">
                        {{ description }}
                    </p>
                </div>
                <slot />
            </div>
        </div>
    </div>
</template>

<script>
export default {
    name: 'Step',
    props: {
        step: {
            type: String,
            required: true
        },
        title: {
            type: String,
            required: true
        },
        description: {
            type: String,
            default: ''
        }
    },
}
</script>
