<template>
    <div class="[&>*:not(:last-child)]:border-b [&>*:not(:last-child)]:border-b-gray-300">
        <slot />
    </div>
</template>

<script>
export default {
    name: "Stages",
    provide() {
        return {
            isActiveStage: (stage) => this.currentStage === stage && (!this.isTransitioning),
            isStageComplete: (stage) => this.currentStage > stage,
        }
    },
    data() {
        return {
            currentStage: 1,
            isTransitioning: false,
        }
    },
    methods: {
        async nextStage() {
            if (this.isTransitioning) return;

            this.isTransitioning = true;

            await new Promise(resolve => setTimeout(resolve, 5));

            this.currentStage++;
            this.isTransitioning = false;
        },
        async previousStage() {
            if (this.currentStage > 1 && !this.isTransitioning) {
                this.isTransitioning = true;

                // Wait 50ms for the old content to fully disappear
                await new Promise(resolve => setTimeout(resolve, 5));

                this.currentStage--;
                this.isTransitioning = false;
            }
        },
    }
}
</script>
