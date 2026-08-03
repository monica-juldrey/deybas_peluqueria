<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import Modal from '@/Components/Modal.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    employees: Array,
});

const confirmDelete = ref(false);
const employeeToDelete = ref(null);

function openDeleteModal(employee) {
    employeeToDelete.value = employee;
    confirmDelete.value = true;
}

function deleteEmployee() {
    if (employeeToDelete.value) {
        router.delete(route('admin.employees.destroy', employeeToDelete.value.id), {
            onSuccess: () => {
                confirmDelete.value = false;
                employeeToDelete.value = null;
            },
        });
    }
}
</script>

<template>
    <Head title="Empleados" />

    <AdminLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    Empleados
                </h2>
                <Link
                    :href="route('admin.employees.create')"
                    class="inline-flex items-center rounded-md bg-gray-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white transition duration-150 ease-in-out hover:bg-gray-700 focus:bg-gray-700 focus:outline-none active:bg-gray-900"
                >
                    Nuevo Empleado
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                    Color
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                    Nombre
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                    Email
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                    Deuda pendiente
                                </th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">
                                    Creado
                                </th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">
                                    Acciones
                                </th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            <tr v-for="employee in employees" :key="employee.id">
                                <td class="whitespace-nowrap px-6 py-4">
                                    <span
                                        class="inline-block h-5 w-5 rounded-full ring-1 ring-gray-300"
                                        :style="{ backgroundColor: employee.display_color }"
                                        :title="employee.color ? employee.display_color : `${employee.display_color} (automático)`"
                                    />
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">
                                    {{ employee.name }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-500">
                                    {{ employee.email }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm">
                                    <span
                                        v-if="Number(employee.outstanding_debt) > 0"
                                        class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800"
                                    >
                                        ${{ Number(employee.outstanding_debt).toLocaleString('es-CO') }}
                                    </span>
                                    <span v-else class="text-gray-400">—</span>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-500">
                                    {{ new Date(employee.created_at).toLocaleDateString() }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                                    <Link
                                        :href="route('admin.employees.edit', employee.id)"
                                        class="me-3 text-indigo-600 hover:text-indigo-900"
                                    >
                                        Editar
                                    </Link>
                                    <button
                                        @click="openDeleteModal(employee)"
                                        class="text-red-600 hover:text-red-900"
                                    >
                                        Eliminar
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="employees.length === 0">
                                <td colspan="6" class="px-6 py-4 text-center text-sm text-gray-500">
                                    No hay empleados registrados.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <Modal :show="confirmDelete" @close="confirmDelete = false">
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900">
                    Eliminar Empleado
                </h2>
                <p class="mt-1 text-sm text-gray-600">
                    ¿Estás seguro de que deseas eliminar a {{ employeeToDelete?.name }}? Esta acción no se puede deshacer.
                </p>
                <div class="mt-6 flex justify-end">
                    <SecondaryButton @click="confirmDelete = false" class="me-3">
                        Cancelar
                    </SecondaryButton>
                    <DangerButton @click="deleteEmployee">
                        Eliminar
                    </DangerButton>
                </div>
            </div>
        </Modal>
    </AdminLayout>
</template>
