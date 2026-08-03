<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmployeeBlockForm from '@/Components/EmployeeBlockForm.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    block: Object,
    employees: Array,
});

const form = useForm({
    employee_id: props.block.employee_id,
    date_from: (props.block.date_from ?? '').substring(0, 10),
    date_to: (props.block.date_to ?? '').substring(0, 10),
    // Trimmed to HH:mm because that is what <input type="time"> accepts and what
    // the date_format:H:i rule validates; the column stores HH:mm:ss.
    start_time: props.block.start_time ? props.block.start_time.substring(0, 5) : null,
    end_time: props.block.end_time ? props.block.end_time.substring(0, 5) : null,
    reason: props.block.reason,
    is_active: props.block.is_active,
});

function submit() {
    form.patch(route('admin.employee-blocks.update', props.block.id));
}
</script>

<template>
    <Head title="Editar Bloqueo" />

    <AdminLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Editar Bloqueo</h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-3xl sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <form @submit.prevent="submit" class="p-6">
                        <EmployeeBlockForm :form="form" :employees="employees" />

                        <div class="mt-4 rounded-md border border-gray-200 p-4">
                            <label class="inline-flex items-center gap-2 text-sm font-medium text-gray-700">
                                <input type="checkbox" v-model="form.is_active" class="rounded border-gray-300" />
                                Bloqueo activo
                            </label>
                            <p class="mt-1 text-xs text-gray-500">
                                Un bloqueo inactivo se conserva como registro pero no impide asignaciones.
                            </p>
                        </div>

                        <div class="mt-6 flex items-center justify-end">
                            <Link
                                :href="route('admin.employee-blocks.index')"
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
            </div>
        </div>
    </AdminLayout>
</template>
