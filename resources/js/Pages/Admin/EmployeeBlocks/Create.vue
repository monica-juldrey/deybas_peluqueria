<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmployeeBlockForm from '@/Components/EmployeeBlockForm.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    employees: Array,
    defaults: Object,
});

const today = new Date().toISOString().substring(0, 10);

const form = useForm({
    employee_id: props.defaults?.employee_id ? Number(props.defaults.employee_id) : null,
    date_from: props.defaults?.date_from ?? today,
    date_to: props.defaults?.date_to ?? today,
    // Null times mean full-day, which is the safest default for "block this day".
    start_time: null,
    end_time: null,
    reason: '',
});

function submit() {
    form.post(route('admin.employee-blocks.store'));
}
</script>

<template>
    <Head title="Nuevo Bloqueo" />

    <AdminLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Nuevo Bloqueo</h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <form @submit.prevent="submit" class="p-6">
                        <EmployeeBlockForm :form="form" :employees="employees" />

                        <div class="mt-6 flex items-center justify-end">
                            <Link
                                :href="route('admin.employee-blocks.index')"
                                class="me-3 text-sm text-gray-600 underline hover:text-gray-900"
                            >
                                Cancelar
                            </Link>
                            <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                                Crear Bloqueo
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
