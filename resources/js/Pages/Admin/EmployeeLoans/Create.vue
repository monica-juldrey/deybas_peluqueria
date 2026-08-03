<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmployeeLoanForm from '@/Components/EmployeeLoanForm.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    employees: Array,
    defaults: Object,
});

const form = useForm({
    employee_id: props.defaults?.employee_id ? Number(props.defaults.employee_id) : null,
    amount: '',
    loan_date: new Date().toISOString().substring(0, 10),
    description: '',
});

function submit() {
    form.post(route('admin.employee-loans.store'));
}
</script>

<template>
    <Head title="Nuevo Préstamo" />

    <AdminLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Nuevo Préstamo</h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <form @submit.prevent="submit" class="p-6">
                        <EmployeeLoanForm :form="form" :employees="employees" />

                        <div class="mt-6 flex items-center justify-end">
                            <Link
                                :href="route('admin.employee-loans.index')"
                                class="me-3 text-sm text-gray-600 underline hover:text-gray-900"
                            >
                                Cancelar
                            </Link>
                            <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                                Registrar Préstamo
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
