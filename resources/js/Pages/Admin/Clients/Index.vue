<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import Modal from '@/Components/Modal.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({ clients: Array });

const confirmDelete = ref(false);
const clientToDelete = ref(null);

function openDeleteModal(client) {
    clientToDelete.value = client;
    confirmDelete.value = true;
}

function deleteClient() {
    if (clientToDelete.value) {
        router.delete(route('admin.clients.destroy', clientToDelete.value.id), {
            onSuccess: () => { confirmDelete.value = false; clientToDelete.value = null; },
        });
    }
}
</script>

<template>
    <Head title="Clientes" />
    <AdminLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Clientes</h2>
                <Link :href="route('admin.clients.create')" class="inline-flex items-center rounded-md bg-gray-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-gray-700">
                    Nuevo Cliente
                </Link>
            </div>
        </template>
        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Nombre</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Documento</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Celular</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Email</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            <tr v-for="client in clients" :key="client.id">
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">{{ client.name }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-500">{{ client.document || '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-500">{{ client.phone || '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-500">{{ client.email || '—' }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                                    <Link :href="route('admin.clients.edit', client.id)" class="me-3 text-indigo-600 hover:text-indigo-900">Editar</Link>
                                    <button @click="openDeleteModal(client)" class="text-red-600 hover:text-red-900">Eliminar</button>
                                </td>
                            </tr>
                            <tr v-if="clients.length === 0">
                                <td colspan="5" class="px-6 py-4 text-center text-sm text-gray-500">No hay clientes registrados.</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <Modal :show="confirmDelete" @close="confirmDelete = false">
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900">Eliminar Cliente</h2>
                <p class="mt-1 text-sm text-gray-600">¿Estás seguro de que deseas eliminar a {{ clientToDelete?.name }}?</p>
                <div class="mt-6 flex justify-end">
                    <SecondaryButton @click="confirmDelete = false" class="me-3">Cancelar</SecondaryButton>
                    <DangerButton @click="deleteClient">Eliminar</DangerButton>
                </div>
            </div>
        </Modal>
    </AdminLayout>
</template>
