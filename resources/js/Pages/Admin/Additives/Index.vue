<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import Modal from '@/Components/Modal.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ additives: Array });
const confirmDelete = ref(false);
const itemToDelete = ref(null);
function openDelete(item) { itemToDelete.value = item; confirmDelete.value = true; }
function doDelete() { router.delete(route('admin.additives.destroy', itemToDelete.value.id), { onSuccess: () => { confirmDelete.value = false; itemToDelete.value = null; } }); }
function fmt(v) { return v ? '$' + Number(v).toLocaleString() : '—'; }
</script>

<template>
    <Head title="Adicionales" />
    <AdminLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Adicionales</h2>
                <Link :href="route('admin.additives.create')" class="inline-flex items-center rounded-md bg-gray-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-gray-700">Nuevo</Link>
            </div>
        </template>
        <div class="py-12"><div class="mx-auto max-w-7xl sm:px-6 lg:px-8"><div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50"><tr>
                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Nombre</th>
                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Precio Sugerido</th>
                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Activo</th>
                    <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Acciones</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-200 bg-white">
                    <tr v-for="a in additives" :key="a.id">
                        <td class="px-6 py-4 text-sm text-gray-900">{{ a.name }}</td>
                        <td class="px-6 py-4 text-sm text-gray-500">{{ fmt(a.default_price) }}</td>
                        <td class="px-6 py-4 text-sm">{{ a.is_active ? 'Si' : 'No' }}</td>
                        <td class="px-6 py-4 text-right text-sm font-medium">
                            <Link :href="route('admin.additives.edit', a.id)" class="me-3 text-indigo-600 hover:text-indigo-900">Editar</Link>
                            <button @click="openDelete(a)" class="text-red-600 hover:text-red-900">Eliminar</button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div></div></div>
        <Modal :show="confirmDelete" @close="confirmDelete = false">
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900">Eliminar Adicional</h2>
                <div class="mt-6 flex justify-end"><SecondaryButton @click="confirmDelete = false" class="me-3">Cancelar</SecondaryButton><DangerButton @click="doDelete">Eliminar</DangerButton></div>
            </div>
        </Modal>
    </AdminLayout>
</template>
