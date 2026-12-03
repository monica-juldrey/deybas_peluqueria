<script setup>
import DailyScheduleGrid from '@/Components/DailyScheduleGrid.vue';
import { ref } from 'vue';

// Day grid with its own previous/next day navigation. The displayed day is
// local state, so it is shared by admin and employee pages.
defineProps({
    attentions: { type: Array, required: true },
    employees: { type: Array, required: true },
    blocks: { type: Array, default: () => [] },
    readonly: { type: Boolean, default: false },
});

const emit = defineEmits(['select-service', 'create-slot']);

function localDateString(d) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

const gridDate = ref(localDateString(new Date()));

function shiftDay(delta) {
    const d = new Date(gridDate.value + 'T12:00:00');
    d.setDate(d.getDate() + delta);
    gridDate.value = localDateString(d);
}
</script>

<template>
    <DailyScheduleGrid
        :attentions="attentions"
        :employees="employees"
        :blocks="blocks"
        :readonly="readonly"
        :date="gridDate"
        @prev-day="shiftDay(-1)"
        @next-day="shiftDay(1)"
        @select-service="emit('select-service', $event)"
        @create-slot="emit('create-slot', $event)"
    />
</template>
