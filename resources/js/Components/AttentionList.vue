<script setup>
import { Link } from '@inertiajs/vue3';

// Attention table shared by admin and employee pages. `showRoute` is the
// route name of the detail page (admin.attentions.show / employee.attentions.show);
// per-row extra actions can be injected through the `actions` slot.
defineProps({
    attentions: { type: Array, required: true },
    showRoute: { type: String, required: true },
    emptyMessage: { type: String, default: 'No hay atenciones registradas.' },
});

const statusLabels = {
    reserved: 'Reservada',
    in_progress: 'En Atención',
    closed: 'Cerrada',
    paid: 'Pagada',
    cancelled: 'Cancelada',
};

const statusColors = {
    reserved: 'bg-yellow-100 text-yellow-800',
    in_progress: 'bg-blue-100 text-blue-800',
    closed: 'bg-orange-100 text-orange-800',
    paid: 'bg-green-100 text-green-800',
    cancelled: 'bg-gray-200 text-gray-700',
};

function formatCurrency(value) {
    return '$' + Number(value || 0).toLocaleString('es-CO');
}

function formatDateShort(dateStr) {
    if (!dateStr) return '—';
    const d = new Date(dateStr.substring(0, 10) + 'T12:00:00');
    return d.toLocaleDateString('es-CO');
}

function formatTime(time) {
    if (!time) return '';
    const [h, m] = time.substring(0, 5).split(':').map(Number);
    const period = h >= 12 ? 'PM' : 'AM';
    const hour12 = h % 12 || 12;
    return `${hour12}:${String(m).padStart(2, '0')} ${period}`;
}

function employeeNames(attention) {
    const names = [...new Set((attention.services || []).map(s => s.employee?.name).filter(Boolean))];
    return names.join(', ') || '—';
}
</script>

<template>
    <div class="overflow-x-auto bg-white shadow-sm sm:rounded-lg">
        <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
                <tr>
                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Fecha</th>
                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Cliente</th>
                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Empleado(s)</th>
                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Servicios</th>
                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Estado</th>
                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Total</th>
                    <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 bg-white">
                <tr v-for="attention in attentions" :key="attention.id">
                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">
                        {{ formatDateShort(attention.scheduled_date) }}
                        <span v-if="attention.scheduled_time" class="text-gray-500 ml-1">{{ formatTime(attention.scheduled_time) }}</span>
                    </td>
                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">
                        {{ attention.client?.name || '—' }}
                    </td>
                    <td class="px-6 py-4 text-sm text-gray-500">
                        {{ employeeNames(attention) }}
                    </td>
                    <td class="px-6 py-4 text-sm text-gray-500">
                        {{ attention.services?.length || 0 }} servicio(s)
                    </td>
                    <td class="whitespace-nowrap px-6 py-4">
                        <span :class="['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium', statusColors[attention.status]]">
                            {{ statusLabels[attention.status] }}
                        </span>
                    </td>
                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">
                        {{ attention.status === 'paid' || attention.status === 'closed' ? formatCurrency(attention.final_total) : formatCurrency(attention.estimated_total) }}
                    </td>
                    <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                        <Link :href="route(showRoute, attention.id)" class="me-3 text-indigo-600 hover:text-indigo-900">Ver</Link>
                        <slot name="actions" :attention="attention" />
                    </td>
                </tr>
                <tr v-if="attentions.length === 0">
                    <td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500">{{ emptyMessage }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
