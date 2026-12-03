<script setup>
// Calendar / grid / list view switcher shared by admin and employee pages.
const props = defineProps({
    modelValue: { type: String, required: true },
    tabs: {
        type: Array,
        default: () => [
            { key: 'calendar', label: 'Calendario' },
            { key: 'grid', label: 'Grilla' },
            { key: 'list', label: 'Lista' },
        ],
    },
});

const emit = defineEmits(['update:modelValue']);
</script>

<template>
    <div class="mb-6 flex gap-1 rounded-lg bg-gray-100 p-1" role="tablist">
        <button
            v-for="tab in tabs"
            :key="tab.key"
            type="button"
            role="tab"
            :aria-selected="modelValue === tab.key"
            @click="emit('update:modelValue', tab.key)"
            :class="['flex-1 rounded-md px-4 py-2 text-sm font-medium transition', modelValue === tab.key ? 'bg-white text-gray-900 shadow' : 'text-gray-500 hover:text-gray-700']"
        >
            {{ tab.label }}
        </button>
    </div>
</template>
