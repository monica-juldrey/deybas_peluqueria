<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import Modal from '@/Components/Modal.vue';
import MonthlyCalendar from '@/Components/MonthlyCalendar.vue';
import DailyScheduleGrid from '@/Components/DailyScheduleGrid.vue';
import ServiceDetailModal from '@/Components/ServiceDetailModal.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    attentions: Array,
    employees: Array,
    blocks: { type: Array, default: () => [] },
    calendarYear: Number,
    calendarMonth: Number,
});

const activeTab = ref('calendar');

const statusLabels = {
    reserved: 'Reservada',
    in_progress: 'En Atención',
    closed: 'Cerrada',
    paid: 'Pagada',
    cancelled: 'Cancelada',
};

const statusColors = {
    reserved: 'bg-yellow-100 text-yellow-800',
    in_progress: 'bg-blue-100 text-blue-800',
    closed: 'bg-orange-100 text-orange-800',
    paid: 'bg-green-100 text-green-800',
    cancelled: 'bg-gray-200 text-gray-700',
};

const confirmDelete = ref(false);
const attentionToDelete = ref(null);
const selectedService = ref(null);
const gridDate = ref(localDateString(new Date()));
const confirmCancel = ref(false);
const attentionToCancel = ref(null);
const cancelForm = useForm({ reason: '' });

function openCancelModal(attention) {
    attentionToCancel.value = attention;
    cancelForm.reset();
    confirmCancel.value = true;
}

function submitCancel() {
    if (!attentionToCancel.value) return;

    cancelForm.post(route('admin.attentions.cancel', attentionToCancel.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            confirmCancel.value = false;
            attentionToCancel.value = null;
            cancelForm.reset();
        },
    });
}

function localDateString(d) {
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
}

function openDeleteModal(attention) {
    attentionToDelete.value = attention;
    confirmDelete.value = true;
}

function deleteAttention() {
    if (attentionToDelete.value) {
        router.delete(route('admin.attentions.destroy', attentionToDelete.value.id), {
            onSuccess: () => { confirmDelete.value = false; attentionToDelete.value = null; },
        });
    }
}

function formatCurrency(value) {
    return '$' + Number(value || 0).toLocaleString('es-CO');
}

function formatDateShort(dateStr) {
    if (!dateStr) return '—';
    const d = new Date(dateStr.substring(0, 10) + 'T12:00:00');
    return d.toLocaleDateString('es-CO');
}

function formatTime(time) {
    if (!time) return '';
    const [h, m] = time.substring(0, 5).split(':').map(Number);
    const period = h >= 12 ? 'PM' : 'AM';
    const hour12 = h % 12 || 12;
    return `${hour12}:${String(m).padStart(2, '0')} ${period}`;
}

function employeeNames(attention) {
    const names = [...new Set((attention.services || []).map(s => s.employee?.name).filter(Boolean))];
    return names.join(', ') || '—';
}

function prevMonth() {
    const m = props.calendarMonth === 1 ? 12 : props.calendarMonth - 1;
    const y = props.calendarMonth === 1 ? props.calendarYear - 1 : props.calendarYear;
    router.get(route('admin.attentions.index'), { year: y, month: m }, { preserveState: true, replace: true });
}

function nextMonth() {
    const m = props.calendarMonth === 12 ? 1 : props.calendarMonth + 1;
    const y = props.calendarMonth === 12 ? props.calendarYear + 1 : props.calendarYear;
    router.get(route('admin.attentions.index'), { year: y, month: m }, { preserveState: true, replace: true });
}

function handleSelectService(item) {
    selectedService.value = item;
}

function handleCreateForDate(payload) {
    router.get(route('admin.attentions.create'), { date: payload.date });
}

function prevDay() {
    const d = new Date(gridDate.value + 'T12:00:00');
    d.setDate(d.getDate() - 1);
    gridDate.value = localDateString(d);
}

function nextDay() {
    const d = new Date(gridDate.value + 'T12:00:00');
    d.setDate(d.getDate() + 1);
    gridDate.value = localDateString(d);
}

function handleCreateSlot(payload) {
    router.get(route('admin.attentions.create'), { date: payload.date, time: payload.time, employee_id: payload.employeeId });
}
</script>

<template>
    <Head title="Atenciones" />
    <AdminLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">Atenciones</h2>
                <Link :href="route('admin.attentions.create')" class="inline-flex items-center rounded-md bg-gray-800 px-4 py-2 text-xs font-semibold uppercase tracking-widest text-white hover:bg-gray-700">
                    Nueva Atención
                </Link>
            </div>
        </template>
        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <!-- Tabs -->
                <div class="mb-6 flex gap-1 rounded-lg bg-gray-100 p-1">
                    <button @click="activeTab = 'calendar'"
                        :class="['flex-1 rounded-md px-4 py-2 text-sm font-medium transition', activeTab === 'calendar' ? 'bg-white text-gray-900 shadow' : 'text-gray-500 hover:text-gray-700']">
                        Calendario
                    </button>
                    <button @click="activeTab = 'grid'"
                        :class="['flex-1 rounded-md px-4 py-2 text-sm font-medium transition', activeTab === 'grid' ? 'bg-white text-gray-900 shadow' : 'text-gray-500 hover:text-gray-700']">
                        Grilla
                    </button>
                    <button @click="activeTab = 'list'"
                        :class="['flex-1 rounded-md px-4 py-2 text-sm font-medium transition', activeTab === 'list' ? 'bg-white text-gray-900 shadow' : 'text-gray-500 hover:text-gray-700']">
                        Lista
                    </button>
                </div>

                <!-- Calendario -->
                <div v-if="activeTab === 'calendar'">
                    <MonthlyCalendar
                        :attentions="attentions"
                        :employees="employees"
                        :year="calendarYear"
                        :month="calendarMonth"
                        @prev-month="prevMonth"
                        @next-month="nextMonth"
                        @select-service="handleSelectService"
                        @create-for-date="handleCreateForDate"
                    />
                </div>

                <!-- Grilla -->
                <div v-if="activeTab === 'grid'">
                    <DailyScheduleGrid
                        :attentions="attentions"
                        :employees="employees"
                        :blocks="blocks"
                        :date="gridDate"
                        @prev-day="prevDay"
                        @next-day="nextDay"
                        @select-service="handleSelectService"
                        @create-slot="handleCreateSlot"
                    />
                </div>

                <!-- Lista -->
                <div v-if="activeTab === 'list'">
                    <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead class="bg-gray-50">
                                <tr>
                                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Fecha</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Cliente</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Empleado(s)</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Servicios</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Estado</th>
                                    <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Total</th>
                                    <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 bg-white">
                                <tr v-for="attention in attentions" :key="attention.id">
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">
                                        {{ formatDateShort(attention.scheduled_date) }}
                                        <span v-if="attention.scheduled_time" class="text-gray-500 ml-1">{{ formatTime(attention.scheduled_time) }}</span>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">
                                        {{ attention.client?.name || '—' }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-500">
                                        {{ employeeNames(attention) }}
                                    </td>
                                    <td class="px-6 py-4 text-sm text-gray-500">
                                        {{ attention.services?.length || 0 }} servicio(s)
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4">
                                        <span :class="['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium', statusColors[attention.status]]">
                                            {{ statusLabels[attention.status] }}
                                        </span>
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-900">
                                        {{ attention.status === 'paid' || attention.status === 'closed' ? formatCurrency(attention.final_total) : formatCurrency(attention.estimated_total) }}
                                    </td>
                                    <td class="whitespace-nowrap px-6 py-4 text-right text-sm font-medium">
                                        <Link :href="route('admin.attentions.show', attention.id)" class="me-3 text-indigo-600 hover:text-indigo-900">Ver</Link>
                                        <button v-if="attention.status !== 'cancelled'" @click="openCancelModal(attention)" class="me-3 text-red-600 hover:text-red-900">Cancelar</button>
                                        <button v-if="attention.status === 'reserved'" @click="openDeleteModal(attention)" class="text-red-600 hover:text-red-900">Eliminar</button>
                                    </td>
                                </tr>
                                <tr v-if="attentions.length === 0">
                                    <td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500">No hay atenciones registradas.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <ServiceDetailModal
            :show="!!selectedService"
            :service="selectedService"
            detail-route="admin.attentions.show"
            @close="selectedService = null"
        />

        <Modal :show="confirmDelete" @close="confirmDelete = false">
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900">Eliminar Atención</h2>
                <p class="mt-1 text-sm text-gray-600">¿Estás seguro de que deseas eliminar esta atención?</p>
                <div class="mt-6 flex justify-end">
                    <SecondaryButton @click="confirmDelete = false" class="me-3">Cancelar</SecondaryButton>
                    <DangerButton @click="deleteAttention">Eliminar</DangerButton>
                </div>
            </div>
        </Modal>

        <Modal :show="confirmCancel" @close="confirmCancel = false">
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900">Cancelar Atención #{{ attentionToCancel?.id }}</h2>
                <p class="mt-1 text-sm text-gray-600">
                    La atención pasará a estado <strong>Cancelada</strong> y liberará el bloqueo de tiempo del empleado.
                    Esta acción no se puede deshacer.
                </p>
                <div class="mt-4 space-y-4">
                    <div>
                        <InputLabel for="cancel_reason" value="Motivo de cancelación *" />
                        <textarea id="cancel_reason" v-model="cancelForm.reason" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" rows="3" placeholder="Ej: el cliente no asistió..." />
                        <InputError :message="cancelForm.errors.reason" class="mt-2" />
                    </div>
                </div>
                <div class="mt-6 flex justify-end">
                    <SecondaryButton @click="confirmCancel = false" class="me-3">Volver</SecondaryButton>
                    <DangerButton @click="submitCancel" :disabled="cancelForm.processing">Cancelar Atención</DangerButton>
                </div>
            </div>
        </Modal>
    </AdminLayout>
</template>
