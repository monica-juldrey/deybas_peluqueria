<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import Modal from '@/Components/Modal.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { Head, Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    blocks: Array,
    employees: Array,
    filters: Object,
});

const employeeFilter = ref(props.filters?.employee_id ?? '');
const includeInactive = ref(props.filters?.include_inactive ?? false);

const confirmDeactivate = ref(false);
const blockToDeactivate = ref(null);

function applyFilters() {
    router.get(
        route('admin.employee-blocks.index'),
        {
            employee_id: employeeFilter.value || undefined,
            include_inactive: includeInactive.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

function openDeactivateModal(block) {
    blockToDeactivate.value = block;
    confirmDeactivate.value = true;
}

function deactivate() {
    if (!blockToDeactivate.value) return;

    router.delete(route('admin.employee-blocks.destroy', blockToDeactivate.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            confirmDeactivate.value = false;
            blockToDeactivate.value = null;
        },
    });
}

function formatDate(value) {
    if (!value) return '—';
    return new Date(value.substring(0, 10) + 'T12:00:00').toLocaleDateString('es-CO');
}

function formatTime(time) {
    if (!time) return '';
    const [h, m] = time.substring(0, 5).split(':').map(Number);
    const period = h >= 12 ? 'PM' : 'AM';
    return `${h % 12 || 12}:${String(m).padStart(2, '0')} ${period}`;
}

function windowLabel(block) {
    if (!block.start_time || !block.end_time) return 'Día completo';
    return `${formatTime(block.start_time)} — ${formatTime(block.end_time)}`;
}

function rangeLabel(block) {
    const from = formatDate(block.date_from);
    const to = formatDate(block.date_to);
    return from === to ? from : `${from} al ${to}`;
}
</script>

<template>
    <Head title="Bloqueos" />

    <AdminLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Bloqueos de agenda</h2>
                <Link
                    :href="route('admin.employee-blocks.create')"
                    class="inline-flex items-center rounded-md bg-gray-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-gray-700"
                >
                    Nuevo Bloqueo
                </Link>
            </div>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <p class="mb-4 text-sm text-gray-600">
                    Un bloqueo impide asignar servicios a un empleado en ese rango. No se puede crear
                    sobre atenciones ya programadas: primero hay que cancelarlas o reprogramarlas.
                </p>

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
                            v-model="includeInactive"
                            @change="applyFilters"
                            class="rounded border-gray-300"
                        />
                        Mostrar desactivados
                    </label>
                </div>

                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Empleado</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Fechas</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Horario</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Motivo</th>
                                <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Estado</th>
                                <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 bg-white">
                            <tr v-for="block in blocks" :key="block.id" :class="block.is_active ? '' : 'bg-gray-50 text-gray-400'">
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">
                                    <span class="inline-flex items-center gap-2">
                                        <span
                                            class="inline-block h-2.5 w-2.5 rounded-full ring-1 ring-gray-300"
                                            :style="{ backgroundColor: block.employee?.display_color }"
                                        />
                                        {{ block.employee?.name || '—' }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ rangeLabel(block) }}</td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-600">{{ windowLabel(block) }}</td>
                                <td class="px-6 py-4 text-sm text-gray-600">{{ block.reason }}</td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    <span
                                        :class="[
                                            'inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium',
                                            block.is_active ? 'bg-red-100 text-red-800' : 'bg-gray-200 text-gray-600',
                                        ]"
                                    >
                                        {{ block.is_active ? 'Activo' : 'Desactivado' }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                                    <Link
                                        :href="route('admin.employee-blocks.edit', block.id)"
                                        class="me-3 text-indigo-600 hover:text-indigo-900"
                                    >
                                        Editar
                                    </Link>
                                    <button
                                        v-if="block.is_active"
                                        @click="openDeactivateModal(block)"
                                        class="text-red-600 hover:text-red-900"
                                    >
                                        Desactivar
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="blocks.length === 0">
                                <td colspan="6" class="px-6 py-4 text-center text-sm text-gray-500">
                                    No hay bloqueos registrados.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <Modal :show="confirmDeactivate" @close="confirmDeactivate = false">
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900">Desactivar bloqueo</h2>
                <p class="mt-1 text-sm text-gray-600">
                    El bloqueo dejará de impedir asignaciones, pero se conserva el registro de
                    <strong>{{ blockToDeactivate?.reason }}</strong> para consulta.
                </p>
                <div class="mt-6 flex justify-end">
                    <SecondaryButton @click="confirmDeactivate = false" class="me-3">Volver</SecondaryButton>
                    <DangerButton @click="deactivate">Desactivar</DangerButton>
                </div>
            </div>
        </Modal>
    </AdminLayout>
</template>
