<script setup>
import { computed } from 'vue';

const props = defineProps({
    attentions: { type: Array, required: true },
    employees: { type: Array, required: true },
    date: { type: String, required: true },
});

const emit = defineEmits(['prev-day', 'next-day', 'select-service', 'create-slot']);

const SLOT_MINUTES = 30;

const timeSlots = computed(() => {
    const slots = [];
    for (let h = 8; h < 20; h++) {
        slots.push(`${String(h).padStart(2, '0')}:00`);
        slots.push(`${String(h).padStart(2, '0')}:30`);
    }
    return slots;
});

const dateFormatted = computed(() => {
    const d = new Date(props.date + 'T12:00:00');
    return d.toLocaleDateString('es-CO', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
});

function timeToMinutes(t) {
    const [h, m] = t.split(':').map(Number);
    return h * 60 + m;
}

function minutesToSlotIndex(minutes) {
    return Math.floor((minutes - timeToMinutes(timeSlots.value[0])) / SLOT_MINUTES);
}

const grid = computed(() => {
    const result = {};
    for (const emp of props.employees) {
        result[emp.id] = [];
        for (let i = 0; i < timeSlots.value.length; i++) {
            result[emp.id][i] = null;
        }
    }

    for (const attention of props.attentions) {
        // S4: cancelled attentions no longer occupy their slot — hide them from
        // the grid so a rebooked slot is not drawn as colliding. Index/Show
        // still surface the cancelled status from the same data.
        if (attention.status === 'cancelled') continue;
        if (!attention.scheduled_date || attention.scheduled_date.substring(0, 10) !== props.date) continue;
        if (!attention.scheduled_time) continue;

        const startTime = attention.scheduled_time.substring(0, 5);
        const endTime = attention.scheduled_end_time
            ? attention.scheduled_end_time.substring(0, 5)
            : null;

        const startMinutes = timeToMinutes(startTime);

        let spanSlots = 1;
        if (endTime) {
            const endMinutes = timeToMinutes(endTime);
            spanSlots = Math.max(1, Math.ceil((endMinutes - startMinutes) / SLOT_MINUTES));
        }

        const startSlot = minutesToSlotIndex(startMinutes);
        spanSlots = Math.min(spanSlots, timeSlots.value.length - startSlot);

        const serviceName = attention.services?.[0]?.service?.name || 'Servicio';
        const clientName = attention.client?.name || 'Cliente';

        for (const s of (attention.services || [])) {
            const empId = s.employee_id;
            if (!empId || !result[empId]) continue;

            result[empId][startSlot] = {
                attentionId: attention.id,
                serviceId: s.id,
                serviceName: s.service?.name || serviceName,
                clientName,
                status: attention.status,
                scheduledTime: attention.scheduled_time,
                scheduledDate: attention.scheduled_date,
                spanSlots,
            };

            for (let j = startSlot + 1; j < startSlot + spanSlots && j < timeSlots.value.length; j++) {
                result[empId][j] = { continues: true };
            }
        }
    }

    return result;
});

const statusColors = {
    reserved: 'bg-yellow-100 text-yellow-800 border-yellow-300',
    in_progress: 'bg-blue-100 text-blue-800 border-blue-300',
    closed: 'bg-orange-100 text-orange-800 border-orange-300',
    paid: 'bg-green-100 text-green-800 border-green-300',
    cancelled: 'bg-gray-200 text-gray-700 border-gray-300',
};

function formatTime(time) {
    if (!time) return '';
    const [h, m] = time.substring(0, 5).split(':').map(Number);
    const period = h >= 12 ? 'PM' : 'AM';
    const hour12 = h % 12 || 12;
    return `${hour12}:${String(m).padStart(2, '0')} ${period}`;
}
</script>

<template>
    <div class="bg-white shadow-sm sm:rounded-lg p-6">
        <div class="flex items-center justify-between mb-4">
            <button @click="emit('prev-day')" class="p-2 rounded-md hover:bg-gray-100 text-gray-600">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
            </button>
            <h3 class="text-lg font-semibold text-gray-900 capitalize">{{ dateFormatted }}</h3>
            <button @click="emit('next-day')" class="p-2 rounded-md hover:bg-gray-100 text-gray-600">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
            </button>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full border border-gray-200">
                <thead>
                    <tr>
                        <th class="sticky left-0 z-10 bg-gray-50 border-r border-b border-gray-200 px-3 py-2 text-xs font-medium text-gray-500 w-20">
                            Hora
                        </th>
                        <th v-for="emp in employees" :key="emp.id"
                            class="border-r border-b border-gray-200 px-3 py-2 text-xs font-medium text-gray-700 bg-gray-50 min-w-[160px] text-center">
                            {{ emp.name }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(slot, slotIndex) in timeSlots" :key="slot">
                        <td class="sticky left-0 z-10 bg-gray-50 border-r border-b border-gray-200 px-3 py-1.5 text-xs font-medium text-gray-500 whitespace-nowrap">
                            {{ formatTime(slot) }}
                        </td>
                        <td v-for="emp in employees" :key="emp.id"
                            v-show="!grid[emp.id]?.[slotIndex]?.continues"
                            :rowspan="grid[emp.id]?.[slotIndex]?.spanSlots || 1"
                            class="border-r border-b border-gray-200 px-1 py-1 align-top"
                            :class="!grid[emp.id]?.[slotIndex] || grid[emp.id]?.[slotIndex]?.continues ? '' : (grid[emp.id]?.[slotIndex]?.spanSlots > 1 ? '' : 'hover:bg-gray-50 cursor-pointer')"
                            @click="grid[emp.id]?.[slotIndex] && !grid[emp.id]?.[slotIndex]?.continues ? null : emit('create-slot', { date, time: slot, employeeId: emp.id })">
                            <div v-if="grid[emp.id]?.[slotIndex] && !grid[emp.id]?.[slotIndex]?.continues"
                                @click.stop="emit('select-service', grid[emp.id][slotIndex])"
                                class="text-xs rounded px-1.5 py-1 border hover:opacity-80 transition"
                                :class="[statusColors[grid[emp.id][slotIndex].status] || 'bg-gray-100 text-gray-800 border-gray-300',
                                         grid[emp.id][slotIndex].spanSlots > 1 ? 'h-full' : '']"
                                :style="grid[emp.id][slotIndex].spanSlots > 1 ? `min-height: ${(grid[emp.id][slotIndex].spanSlots) * 32 - 8}px` : ''"
                                :title="grid[emp.id][slotIndex].clientName + ' — ' + grid[emp.id][slotIndex].serviceName">
                                <span class="font-semibold">{{ grid[emp.id][slotIndex].serviceName }}</span>
                                <span class="block text-[10px] opacity-75">{{ grid[emp.id][slotIndex].clientName }}</span>
                                <span class="block text-[10px] opacity-60">{{ formatTime(grid[emp.id][slotIndex].scheduledTime) }} · {{ grid[emp.id][slotIndex].spanSlots * 30 }} min</span>
                            </div>
                            <div v-else-if="!grid[emp.id]?.[slotIndex]"
                                class="h-full min-h-[32px] flex items-center justify-center hover:bg-gray-50 cursor-pointer"
                                @click.stop="emit('create-slot', { date, time: slot, employeeId: emp.id })">
                                <span class="text-[10px] text-gray-300">+</span>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
