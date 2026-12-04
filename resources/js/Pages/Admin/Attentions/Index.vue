<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DangerButton from '@/Components/DangerButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import Modal from '@/Components/Modal.vue';
import MonthlyCalendar from '@/Components/MonthlyCalendar.vue';
import AttentionGridPanel from '@/Components/AttentionGridPanel.vue';
import AttentionList from '@/Components/AttentionList.vue';
import ViewTabs from '@/Components/ViewTabs.vue';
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

const confirmDelete = ref(false);
const attentionToDelete = ref(null);
const selectedService = ref(null);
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
                <ViewTabs v-model="activeTab" />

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
                    <AttentionGridPanel
                        :attentions="attentions"
                        :employees="employees"
                        :blocks="blocks"
                        @select-service="handleSelectService"
                        @create-slot="handleCreateSlot"
                    />
                </div>

                <!-- Lista -->
                <div v-if="activeTab === 'list'">
                    <AttentionList :attentions="attentions" show-route="admin.attentions.show">
                        <template #actions="{ attention }">
                            <button v-if="attention.status !== 'cancelled'" @click="openCancelModal(attention)" class="me-3 text-red-600 hover:text-red-900">Cancelar</button>
                            <button v-if="attention.status === 'reserved'" @click="openDeleteModal(attention)" class="text-red-600 hover:text-red-900">Eliminar</button>
                        </template>
                    </AttentionList>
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
