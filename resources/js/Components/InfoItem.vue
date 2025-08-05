<template>
    <div class="flex flex-row items-baseline gap-2 text-gray-600" :class="$props.class">
        <span :class="titleClass">{{ title }}</span>
        <span class="relative -bottom-px min-w-6 grow border-b-2 border-dotted border-b-gray-300"></span>
        <span :class="informationClass">{{ information }}</span>
    </div>
</template>

<script>
export default {
    name: "InfoItem",
    props: {
        title: String,
        information: String,
        class: String,
        titleClass: {
            type: String,
            default: "uppercase",
        },
        informationClass: String,
    }
}
</script>
