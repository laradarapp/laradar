<template>
    <div class="">
        <div class="flex flex-row gap-3 items-center p-3 font-semibold">
            <div class="size-6 text-sm text-gray-500 inline-flex items-center justify-center rounded-md bg-white border border-gray-300">
                {{ stage }}
            </div>
            <div class="flex-1 uppercase text-sm font-semibold text-gray-600 tracking-wide">
                {{ title }}
            </div>
            <div v-show="isComplete" class="flex flex-row items-center gap-1 uppercase text-sm text-gray-500 tracking-tighter">
                <Check class="size-4 text-green-700" /> Done
            </div>
        </div>
        <Transition
            enter-active-class="transition-all duration-500 ease-out"
            enter-from-class="opacity-0 transform -translate-y-4"
            enter-to-class="opacity-100 transform translate-y-0"
            leave-active-class="transition-none"
            leave-to-class="opacity-0"
        >
            <div v-if="isActive" class="px-3 pb-3 overflow-hidden">
                <slot />
            </div>
        </Transition>
    </div>
</template>

<script>
import {Check} from 'lucide-vue-next'

export default {
    name: "Stage",
    components: { Check },
    inject: ['isActiveStage', 'isStageComplete'],
    props: {
        stage: {
            type: Number,
            required: true
        },
        title: {
            type: String,
            required: true
        }
    },
    computed: {
        isActive() {
            return this.isActiveStage(this.stage);
        },
        isComplete() {
            return this.isStageComplete(this.stage);
        }
    }
}
</script>
