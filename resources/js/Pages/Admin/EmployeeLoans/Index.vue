<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    loans: Array,
    employees: Array,
    filters: Object,
    totals: Object,
});

const employeeFilter = ref(props.filters?.employee_id ?? '');
const onlyOutstanding = ref(props.filters?.only_outstanding ?? false);

const confirmDelete = ref(false);
const loanToDelete = ref(null);

function applyFilters() {
    router.get(
        route('admin.employee-loans.index'),
        {
            employee_id: employeeFilter.value || undefined,
            only_outstanding: onlyOutstanding.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function openDeleteModal(loan) {
    loanToDelete.value = loan;
    confirmDelete.value = true;
}

function destroy() {
    if (!loanToDelete.value) return;

    router.delete(route('admin.employee-loans.destroy', loanToDelete.value.id), {
        preserveScroll: true,
        onFinish: () => {
            confirmDelete.value = false;
            loanToDelete.value = null;
        },
    });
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
    <Head title="Préstamos" />

    <AdminLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Préstamos a empleados</h2>
                <Link
                    :href="route('admin.employee-loans.create')"
                    class="inline-flex items-center rounded-md bg-gray-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-gray-700"
                >
                    Nuevo Préstamo
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="mb-6 grid gap-4 sm:grid-cols-2">
                    <div class="rounded-lg bg-white p-4 shadow-sm">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Total prestado</p>
                        <p class="mt-1 text-2xl font-semibold text-gray-900">{{ formatCurrency(totals.lent) }}</p>
                    </div>
                    <div class="rounded-lg bg-white p-4 shadow-sm">
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500">Saldo pendiente</p>
                        <p class="mt-1 text-2xl font-semibold text-amber-600">{{ formatCurrency(totals.outstanding) }}</p>
                    </div>
                </div>

                <div class="mb-4 flex flex-wrap items-end gap-4 rounded-lg bg-white p-4 shadow-sm">
                    <div>
                        <label class="block text-xs font-medium uppercase tracking-wide text-gray-500">Empleado</label>
                        <select
                            v-model="employeeFilter"
                            @change="applyFilters"
                            class="mt-1 rounded-md border-gray-300 text-sm shadow-sm"
                        >
                            <option value="">Todos</option>
                            <option v-for="emp in employees" :key="emp.id" :value="emp.id">{{ emp.name }}</option>
                        </select>
                    </div>
                    <label class="inline-flex items-center gap-2 text-sm text-gray-600">
                        <input
                            type="checkbox"
                            v-model="onlyOutstanding"
                            @change="applyFilters"
                            class="rounded border-gray-300"
                        />
                        Solo con saldo pendiente
                    </label>
                </div>

                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Empleado</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Fecha</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Monto</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Saldo</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Descripción</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            <tr v-for="loan in loans" :key="loan.id">
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">
                                    <span class="inline-flex items-center gap-2">
                                        <span
                                            class="inline-block h-2.5 w-2.5 rounded-full ring-1 ring-gray-300"
                                            :style="{ backgroundColor: loan.employee?.display_color }"
                                        />
                                        {{ loan.employee?.name || '—' }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ formatDate(loan.loan_date) }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">{{ formatCurrency(loan.amount) }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm">
                                    <span
                                        :class="[
                                            'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium',
                                            loan.is_paid_off ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800',
                                        ]"
                                    >
                                        {{ loan.is_paid_off ? 'Pagado' : formatCurrency(loan.balance) }}
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-sm text-gray-600">{{ loan.description || '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                                    <Link
                                        :href="route('admin.employee-loans.edit', loan.id)"
                                        class="me-3 text-indigo-600 hover:text-indigo-900"
                                    >
                                        Editar
                                    </Link>
                                    <button @click="openDeleteModal(loan)" class="text-red-600 hover:text-red-900">
                                        Eliminar
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="loans.length === 0">
                                <td colspan="6" class="px-6 py-4 text-center text-sm text-gray-500">
                                    No hay préstamos registrados.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <Modal :show="confirmDelete" @close="confirmDelete = false">
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900">Eliminar préstamo</h2>
                <p class="mt-1 text-sm text-gray-600">
                    Solo se pueden eliminar préstamos sin descuentos aplicados y sin saldo pendiente.
                    Si ya se descontó algo en una liquidación, el registro se conserva.
                </p>
                <div class="mt-6 flex justify-end">
                    <SecondaryButton @click="confirmDelete = false" class="me-3">Volver</SecondaryButton>
                    <DangerButton @click="destroy">Eliminar</DangerButton>
                </div>
            </div>
        </Modal>
    </AdminLayout>
</template>
