<script setup>
import { computed } from 'vue';

const props = defineProps({
    attentions: { type: Array, required: true },
    year: { type: Number, required: true },
    month: { type: Number, required: true },
    // Drives the colour legend. Optional so the component keeps working for any
    // caller that has no employee list at hand.
    employees: { type: Array, default: () => [] },
    // Read-only mode (employee view): hides the "create attention" shortcut.
    readonly: { type: Boolean, default: false },
});

const emit = defineEmits(['prev-month', 'next-month', 'select-service', 'create-for-date']);

const dayNames = ['Lun', 'Mar', 'Mie', 'Jue', 'Vie', 'Sab', 'Dom'];

const monthName = computed(() => {
    const date = new Date(props.year, props.month - 1, 1);
    return date.toLocaleDateString('es-CO', { month: 'long', year: 'numeric' });
});

const today = computed(() => {
    const d = new Date();
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
});

const calendarDays = computed(() => {
    const firstDay = new Date(props.year, props.month - 1, 1);
    const lastDay = new Date(props.year, props.month, 0);
    const daysInMonth = lastDay.getDate();

    let startDow = firstDay.getDay();
    startDow = startDow === 0 ? 6 : startDow - 1;

    const days = [];

    const prevMonthLast = new Date(props.year, props.month - 1, 0);
    for (let i = startDow - 1; i >= 0; i--) {
        const d = prevMonthLast.getDate() - i;
        const m = props.month === 1 ? 12 : props.month - 1;
        const y = props.month === 1 ? props.year - 1 : props.year;
        days.push({
            date: `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`,
            day: d,
            currentMonth: false,
        });
    }

    for (let d = 1; d <= daysInMonth; d++) {
        days.push({
            date: `${props.year}-${String(props.month).padStart(2, '0')}-${String(d).padStart(2, '0')}`,
            day: d,
            currentMonth: true,
        });
    }

    const remaining = 42 - days.length;
    for (let d = 1; d <= remaining; d++) {
        const m = props.month === 12 ? 1 : props.month + 1;
        const y = props.month === 12 ? props.year + 1 : props.year;
        days.push({
            date: `${y}-${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')}`,
            day: d,
            currentMonth: false,
        });
    }

    return days;
});

const attentionsByDate = computed(() => {
    const map = {};
    for (const attention of props.attentions) {
        // A cancelled attention no longer occupies its slot, so it must not
        // clutter the day it was booked for — same rule DailyScheduleGrid
        // applies. The list tab still shows it with its 'Cancelada' status.
        if (attention.status === 'cancelled') continue;
        if (!attention.scheduled_date) continue;
        const dateKey = attention.scheduled_date.substring(0, 10);
        if (!map[dateKey]) map[dateKey] = [];
        for (const s of (attention.services || [])) {
            map[dateKey].push({
                attentionId: attention.id,
                serviceId: s.id,
                serviceName: s.service?.name || 'Servicio',
                clientName: attention.client?.name || 'Cliente',
                status: attention.status,
                scheduledTime: attention.scheduled_time,
                scheduledDate: attention.scheduled_date,
                employeeName: s.employee?.name || null,
                employeeColor: s.employee?.display_color || null,
            });
        }
    }
    return map;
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
            <button @click="emit('prev-month')" class="p-2 rounded-md hover:bg-gray-100 text-gray-600">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                </svg>
            </button>
            <h3 class="text-lg font-semibold text-gray-900 capitalize">{{ monthName }}</h3>
            <button @click="emit('next-month')" class="p-2 rounded-md hover:bg-gray-100 text-gray-600">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
            </button>
        </div>

        <div v-if="employees.length" class="mb-4 flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-gray-100 pb-3">
            <span class="text-xs font-medium uppercase tracking-wide text-gray-400">Empleados</span>
            <span v-for="emp in employees" :key="emp.id" class="inline-flex items-center gap-1.5 text-xs text-gray-600">
                <span class="inline-block h-2.5 w-2.5 rounded-full ring-1 ring-gray-300"
                    :style="{ backgroundColor: emp.display_color }" />
                {{ emp.name }}
            </span>
        </div>

        <div class="grid grid-cols-7 border-l border-t border-gray-200">
            <div v-for="name in dayNames" :key="name"
                class="py-2 text-center text-xs font-medium text-gray-500 bg-gray-50 border-r border-b border-gray-200">
                {{ name }}
            </div>

            <div v-for="(day, i) in calendarDays" :key="i"
                class="min-h-[100px] border-r border-b border-gray-200 p-1"
                :class="day.currentMonth ? 'bg-white' : 'bg-gray-50'">
                <div class="flex items-center justify-between mb-1">
                    <span class="text-sm font-medium"
                        :class="[
                            day.date === today ? 'bg-indigo-600 text-white rounded-full w-6 h-6 flex items-center justify-center' : '',
                            day.currentMonth ? 'text-gray-900' : 'text-gray-400'
                        ]">
                        {{ day.day }}
                    </span>
                </div>

                <div class="space-y-1">
                    <button
                        v-for="item in (attentionsByDate[day.date] || []).slice(0, 3)"
                        :key="item.serviceId"
                        @click="emit('select-service', item)"
                        class="w-full text-left text-xs rounded px-1.5 py-1 border border-l-4 truncate hover:opacity-80 transition"
                        :class="statusColors[item.status] || 'bg-gray-100 text-gray-800 border-gray-300'"
                        :style="item.employeeColor ? { borderColor: item.employeeColor } : null"
                        :title="[item.clientName, item.serviceName, item.employeeName].filter(Boolean).join(' — ')"
                    >
                        <span v-if="item.scheduledTime" class="font-semibold">{{ formatTime(item.scheduledTime) }} </span>
                        {{ item.clientName }}
                    </button>
                    <span v-if="(attentionsByDate[day.date] || []).length > 3"
                        class="text-xs text-gray-500 px-1">
                        +{{ attentionsByDate[day.date].length - 3 }} más
                    </span>
                    <button v-if="day.currentMonth && !readonly"
                        @click.stop="emit('create-for-date', { date: day.date })"
                        class="w-full text-xs text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 rounded px-1 py-0.5 mt-0.5 transition"
                        title="Crear atención">
                        + nueva
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
