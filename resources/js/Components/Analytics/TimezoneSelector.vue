<template>
    <div class="bg-gray-50 rounded-md border border-gray-300 flex flex-row p-1 gap-0.5 text-xs text-gray-500 font-semibold leading-tight">
        <div v-for="option in options"
             :key="option"
             class="px-2 py-1 rounded-md cursor-pointer"
             :class="getClasses(option)"
             @click="select(option)">
            {{ option }}
        </div>
    </div>
</template>

<script>
import { useTimezone } from '@/Composables/useTimezone' // Adjust the path as needed

export default {
    name: "TimezoneSelector",
    setup() {
        const { timezone, setTimezone } = useTimezone()

        return {
            timezone,
            setTimezone
        }
    },
    data() {
        return {
            options: ["UTC", "LOCAL"]
        }
    },
    methods: {
        select(option) {
            this.setTimezone(option)
            this.$emit('change', option) // Emit event for parent components if needed
        },
        getClasses(value) {
            if (value === this.timezone) {
                return "bg-primary text-white"
            }
            return "hover:bg-primary/20"
        }
    },
}
</script>
