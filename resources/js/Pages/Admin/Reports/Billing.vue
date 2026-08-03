<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputLabel from '@/Components/InputLabel.vue';
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    employees: Array,
    filters: Object,
    rows: Array,
    summary: Object,
});

const MONTHS = [
    'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
    'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
];

const year = ref(props.filters?.year ?? new Date().getFullYear());
const month = ref(props.filters?.month ?? new Date().getMonth() + 1);
const employeeId = ref(props.filters?.employee_id ?? '');

// A window around the current year is enough for a salon and keeps the select
// short; the server bounds the value anyway.
const years = computed(() => {
    const current = new Date().getFullYear();
    return Array.from({ length: 6 }, (_, i) => current - 4 + i);
});

const exportUrl = computed(() =>
    route('admin.reports.billing.export', {
        year: year.value,
        month: month.value,
        employee_id: employeeId.value || undefined,
    }),
);

function applyFilters() {
    router.get(
        route('admin.reports.billing'),
        {
            year: year.value,
            month: month.value,
            employee_id: employeeId.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function formatCurrency(value) {
    return '$' + Number(value || 0).toLocaleString('es-CO');
}

function formatDate(value) {
    if (!value) return '—';
    return new Date(value.substring(0, 10) + 'T12:00:00').toLocaleDateString('es-CO');
}
</script>

<template>
    <Head title="Reporte de facturación" />

    <AdminLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Reporte de facturación</h2>
                <!-- A plain anchor, not an Inertia Link: this is a file download,
                     and Inertia would try to parse the xlsx as a page response. -->
                <a
                    :href="exportUrl"
                    class="inline-flex items-center gap-2 rounded-md bg-green-700 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-green-800"
                >
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5 5-5M12 15V3" />
                    </svg>
                    Descargar Excel
                </a>
            </div>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <div class="rounded-lg bg-white p-6 shadow-sm">
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <InputLabel value="Mes" />
                            <select v-model="month" @change="applyFilters" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                <option v-for="(name, index) in MONTHS" :key="name" :value="index + 1">{{ name }}</option>
                            </select>
                        </div>
                        <div>
                            <InputLabel value="Año" />
                            <select v-model="year" @change="applyFilters" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
                            </select>
                        </div>
                        <div>
                            <InputLabel value="Empleado" />
                            <select v-model="employeeId" @change="applyFilters" class="mt-1 block w-full rounded-md border-gray-300 shadow-sm">
                                <option value="">Todos</option>
                                <option v-for="emp in employees" :key="emp.id" :value="emp.id">{{ emp.name }}</option>
                            </select>
                        </div>
                    </div>
                    <p class="mt-4 text-xs text-gray-500">
                        Incluye únicamente atenciones cerradas o pagadas. Las canceladas quedan fuera.
                        El mes se determina por la fecha programada de la atención, igual que en la quincena.
                    </p>
                </div>

                <!-- Summary cards -->
                <div class="grid gap-4 sm:grid-cols-3">
                    <div class="rounded-lg bg-white p-4 shadow-sm">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Servicios</p>
                        <p class="mt-1 text-2xl font-semibold text-gray-900">{{ summary.totals.count }}</p>
                    </div>
                    <div class="rounded-lg bg-white p-4 shadow-sm">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Facturado</p>
                        <p class="mt-1 text-2xl font-semibold text-gray-900">{{ formatCurrency(summary.totals.invoiced) }}</p>
                    </div>
                    <div class="rounded-lg bg-white p-4 shadow-sm">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Comisión acumulada</p>
                        <p class="mt-1 text-2xl font-semibold text-indigo-600">{{ formatCurrency(summary.totals.commission) }}</p>
                    </div>
                </div>

                <!-- Per-employee summary -->
                <div v-if="summary.per_employee.length" class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h3 class="text-sm font-semibold text-gray-900">Resumen por empleado</h3>
                    </div>
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Empleado</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Servicios</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Facturado</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Comisión</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            <tr v-for="entry in summary.per_employee" :key="entry.employee">
                                <td class="whitespace-nowrap px-6 py-3 text-sm text-gray-900">{{ entry.employee }}</td>
                                <td class="whitespace-nowrap px-6 py-3 text-right text-sm text-gray-600">{{ entry.count }}</td>
                                <td class="whitespace-nowrap px-6 py-3 text-right text-sm text-gray-900">{{ formatCurrency(entry.invoiced) }}</td>
                                <td class="whitespace-nowrap px-6 py-3 text-right text-sm text-gray-900">{{ formatCurrency(entry.commission) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Detail -->
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h3 class="text-sm font-semibold text-gray-900">Detalle</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Empleado</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Fecha</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Cliente</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Servicio</th>
                                    <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Facturado</th>
                                    <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Comisión</th>
                                    <th class="px-6 py-3 text-center text-xs font-medium uppercase tracking-wider text-gray-500">Liquidado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                <tr v-for="row in rows" :key="row.id">
                                    <td class="whitespace-nowrap px-6 py-3 text-sm text-gray-900">{{ row.employee }}</td>
                                    <td class="whitespace-nowrap px-6 py-3 text-sm text-gray-600">{{ formatDate(row.date) }}</td>
                                    <td class="whitespace-nowrap px-6 py-3 text-sm text-gray-600">{{ row.client }}</td>
                                    <td class="whitespace-nowrap px-6 py-3 text-sm text-gray-600">{{ row.service }}</td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right text-sm text-gray-900">{{ formatCurrency(row.invoiced) }}</td>
                                    <td class="whitespace-nowrap px-6 py-3 text-right text-sm text-gray-600">{{ formatCurrency(row.commission) }}</td>
                                    <td class="whitespace-nowrap px-6 py-3 text-center">
                                        <span
                                            :class="[
                                                'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium',
                                                row.settled ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600',
                                            ]"
                                        >
                                            {{ row.settled ? 'Sí' : 'No' }}
                                        </span>
                                    </td>
                                </tr>
                                <tr v-if="rows.length === 0">
                                    <td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500">
                                        No hay facturación en el periodo seleccionado.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
