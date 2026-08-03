<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    stats: Object,
    todayAttentions: Array,
    recentAttentions: Array,
    dailyRevenue: Array,
});

const statusLabels = { reserved: 'Reservada', in_progress: 'En Atención', closed: 'Cerrada', paid: 'Pagada', cancelled: 'Cancelada' };
const statusColors = {
    reserved: 'bg-yellow-100 text-yellow-800',
    in_progress: 'bg-blue-100 text-blue-800',
    closed: 'bg-orange-100 text-orange-800',
    paid: 'bg-green-100 text-green-800',
    cancelled: 'bg-gray-200 text-gray-700',
};

function fmt(val) { return '$' + Number(val || 0).toLocaleString('es-CO'); }

function formatTime(time) {
    if (!time) return '—';
    const [h, m] = time.substring(0, 5).split(':').map(Number);
    const period = h >= 12 ? 'PM' : 'AM';
    const hour12 = h % 12 || 12;
    return `${hour12}:${String(m).padStart(2, '0')} ${period}`;
}

const maxRevenue = computed(() => {
    return Math.max(...props.dailyRevenue.map(d => Number(d.total)), 1);
});

function barHeight(total) {
    return Math.max(8, (Number(total) / maxRevenue.value) * 120);
}

function dayLabel(dateStr) {
    const d = new Date(dateStr + 'T12:00:00');
    return d.toLocaleDateString('es-CO', { weekday: 'short', day: 'numeric' });
}

const kpis = computed(() => [
    { label: 'Atenciones Hoy', value: props.stats.attentionsToday, color: 'text-blue-600', bg: 'bg-blue-50' },
    { label: 'Ingresos del Mes', value: fmt(props.stats.monthlyRevenue), color: 'text-green-600', bg: 'bg-green-50' },
    { label: 'Pendiente por Cobrar', value: fmt(props.stats.pendingToCollect), color: 'text-red-600', bg: 'bg-red-50' },
    { label: 'Servicios Activos', value: props.stats.activeServices, color: 'text-indigo-600', bg: 'bg-indigo-50' },
    { label: 'Clientes', value: props.stats.totalClients, color: 'text-purple-600', bg: 'bg-purple-50' },
    { label: 'Empleados', value: props.stats.totalEmployees, color: 'text-teal-600', bg: 'bg-teal-50' },
]);
</script>

<template>
    <Head title="Admin Dashboard" />

    <AdminLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Dashboard
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <!-- KPIs -->
                <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-4">
                    <div v-for="kpi in kpis" :key="kpi.label"
                        class="bg-white shadow-sm sm:rounded-lg p-4 text-center">
                        <p class="text-sm text-gray-500">{{ kpi.label }}</p>
                        <p class="mt-1 text-2xl font-bold" :class="kpi.color">{{ kpi.value }}</p>
                    </div>
                </div>

                <!-- Ingresos últimos 7 días -->
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Ingresos Últimos 7 Días</h3>
                    <div v-if="dailyRevenue.length" class="flex items-end gap-3 h-40">
                        <div v-for="day in dailyRevenue" :key="day.date" class="flex-1 flex flex-col items-center">
                            <span class="text-xs text-gray-500 mb-1">{{ fmt(day.total) }}</span>
                            <div class="w-full bg-indigo-500 rounded-t-md transition-all"
                                :style="{ height: barHeight(day.total) + 'px' }"></div>
                            <span class="text-xs text-gray-500 mt-1 capitalize">{{ dayLabel(day.date) }}</span>
                        </div>
                    </div>
                    <p v-else class="text-sm text-gray-400">No hay pagos registrados en los últimos 7 días.</p>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                    <!-- Atenciones de hoy -->
                    <div class="bg-white shadow-sm sm:rounded-lg p-6">
                        <h3 class="text-lg font-medium text-gray-900 mb-4">Atenciones de Hoy</h3>
                        <div v-if="todayAttentions.length" class="space-y-3">
                            <div v-for="a in todayAttentions" :key="a.id"
                                class="flex items-center justify-between border-b border-gray-100 pb-3 last:border-0">
                                <div>
                                    <p class="text-sm font-medium text-gray-900">{{ a.client?.name }}</p>
                                    <p class="text-xs text-gray-500">
                                        {{ a.services?.map(s => s.service?.name).join(', ') }}
                                    </p>
                                </div>
                                <span :class="['inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium', statusColors[a.status]]">
                                    {{ statusLabels[a.status] }}
                                </span>
                            </div>
                        </div>
                        <p v-else class="text-sm text-gray-400">No hay atenciones registradas hoy.</p>
                    </div>

                    <!-- Últimas atenciones -->
                    <div class="bg-white shadow-sm sm:rounded-lg p-6">
                        <h3 class="text-lg font-medium text-gray-900 mb-4">Últimas Atenciones</h3>
                        <div v-if="recentAttentions.length" class="space-y-3">
                            <Link v-for="a in recentAttentions" :key="a.id"
                                :href="route('admin.attentions.show', a.id)"
                                class="flex items-center justify-between border-b border-gray-100 pb-3 last:border-0 hover:bg-gray-50 -mx-2 px-2 rounded">
                                <div>
                                    <p class="text-sm font-medium text-gray-900">#{{ a.id }} — {{ a.client?.name }}</p>
                                    <p class="text-xs text-gray-500">
                                        {{ a.services?.map(s => s.employee?.name).join(', ') }}
                                        · {{ fmt(a.final_total || a.estimated_total) }}
                                    </p>
                                </div>
                                <span :class="['inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium', statusColors[a.status]]">
                                    {{ statusLabels[a.status] }}
                                </span>
                            </Link>
                        </div>
                        <p v-else class="text-sm text-gray-400">No hay atenciones registradas.</p>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
