<script setup>
import EmployeeLayout from '@/Layouts/EmployeeLayout.vue';
import { Head, Link } from '@inertiajs/vue3';

const props = defineProps({ attentions: Array });

const statusLabels = { reserved: 'Reservada', in_progress: 'En Atención', closed: 'Cerrada', paid: 'Pagada', cancelled: 'Cancelada' };
const statusColors = {
    reserved: 'bg-yellow-100 text-yellow-800',
    in_progress: 'bg-blue-100 text-blue-800',
    closed: 'bg-orange-100 text-orange-800',
    paid: 'bg-green-100 text-green-800',
    cancelled: 'bg-gray-200 text-gray-700',
};

function fmt(val) { return '$' + Number(val || 0).toLocaleString('es-CO'); }
</script>

<template>
    <Head title="Mis Atenciones" />
    <EmployeeLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Mis Atenciones</h2>
        </template>
        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">#</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Cliente</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Estado</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Mis Servicios</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Total Estimado</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            <tr v-for="a in attentions" :key="a.id">
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">{{ a.id }}</td>
                                <td class="px-6 py-4 text-sm text-gray-900">{{ a.client?.name }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm">
                                    <span :class="['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium', statusColors[a.status]]">
                                        {{ statusLabels[a.status] }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-500">
                                    {{ a.services?.map(s => s.service?.name).join(', ') || '—' }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900 text-right">{{ fmt(a.estimated_total) }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                                    <Link :href="route('employee.attentions.show', a.id)" class="text-indigo-600 hover:text-indigo-900">
                                        Ver Detalle
                                    </Link>
                                </td>
                            </tr>
                            <tr v-if="attentions.length === 0">
                                <td colspan="6" class="px-6 py-4 text-center text-sm text-gray-500">
                                    No tienes atenciones asignadas.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </EmployeeLayout>
</template>
