<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmployeeLoanForm from '@/Components/EmployeeLoanForm.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    loan: Object,
    employees: Array,
});

const allocations = computed(() => props.loan.allocations ?? []);

const deducted = computed(() =>
    allocations.value.reduce((sum, allocation) => sum + Number(allocation.amount || 0), 0),
);

const form = useForm({
    employee_id: props.loan.employee_id,
    amount: props.loan.amount,
    loan_date: (props.loan.loan_date ?? '').substring(0, 10),
    description: props.loan.description ?? '',
});

function submit() {
    form.patch(route('admin.employee-loans.update', props.loan.id));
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
    <Head title="Editar Préstamo" />

    <AdminLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Editar Préstamo</h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-3xl space-y-6 sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <form @submit.prevent="submit" class="p-6">
                        <EmployeeLoanForm
                            :form="form"
                            :employees="employees"
                            :lock-employee="allocations.length > 0"
                            :deducted="deducted"
                        />

                        <div class="mt-6 flex items-center justify-end">
                            <Link
                                :href="route('admin.employee-loans.index')"
                                class="me-3 text-sm text-gray-600 underline hover:text-gray-900"
                            >
                                Cancelar
                            </Link>
                            <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                                Actualizar
                            </PrimaryButton>
                        </div>
                    </form>
                </div>

                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <div class="border-b border-gray-200 px-6 py-4">
                        <h3 class="text-sm font-semibold text-gray-900">Descuentos aplicados</h3>
                        <p class="mt-1 text-xs text-gray-500">
                            Saldo pendiente: <strong>{{ formatCurrency(loan.balance) }}</strong>
                        </p>
                    </div>
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Periodo liquidado</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Descontado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            <tr v-for="allocation in allocations" :key="allocation.id">
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">
                                    {{ formatDate(allocation.payment?.date_from) }} — {{ formatDate(allocation.payment?.date_to) }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">
                                    {{ formatCurrency(allocation.amount) }}
                                </td>
                            </tr>
                            <tr v-if="allocations.length === 0">
                                <td colspan="2" class="px-6 py-4 text-center text-sm text-gray-500">
                                    Aún no se ha descontado nada de este préstamo.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
