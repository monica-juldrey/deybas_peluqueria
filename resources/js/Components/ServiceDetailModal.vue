<script setup>
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import { router } from '@inertiajs/vue3';

const props = defineProps({
    show: { type: Boolean, default: false },
    service: { type: Object, default: null },
    detailRoute: { type: String, default: 'employee.attentions.show' },
});

const emit = defineEmits(['close']);

const statusLabels = { reserved: 'Reservada', in_progress: 'En Atención', closed: 'Cerrada', paid: 'Pagada', cancelled: 'Cancelada' };
const statusColors = {
    reserved: 'bg-yellow-100 text-yellow-800',
    in_progress: 'bg-blue-100 text-blue-800',
    closed: 'bg-orange-100 text-orange-800',
    paid: 'bg-green-100 text-green-800',
    cancelled: 'bg-gray-200 text-gray-700',
};

function fmt(val) { return '$' + Number(val || 0).toLocaleString('es-CO'); }

function formatDate(dateStr) {
    if (!dateStr) return '—';
    const d = new Date(dateStr.substring(0, 10) + 'T12:00:00');
    return d.toLocaleDateString('es-CO', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}

function formatTime(time) {
    if (!time) return '';
    const [h, m] = time.substring(0, 5).split(':').map(Number);
    const period = h >= 12 ? 'PM' : 'AM';
    const hour12 = h % 12 || 12;
    return `${hour12}:${String(m).padStart(2, '0')} ${period}`;
}

function goToAttention() {
    if (props.service) {
        router.get(route(props.detailRoute, props.service.attentionId));
    }
}
</script>

<template>
    <Modal :show="show" @close="emit('close')">
        <div v-if="service" class="p-6">
            <div class="flex items-center justify-between mb-4">
                <h2 class="text-lg font-medium text-gray-900">{{ service.serviceName }}</h2>
                <span :class="['inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium', statusColors[service.status]]">
                    {{ statusLabels[service.status] }}
                </span>
            </div>

            <div class="space-y-3 text-sm">
                <div class="flex justify-between border-b border-gray-100 pb-2">
                    <span class="text-gray-500">Cliente</span>
                    <span class="font-medium text-gray-900">{{ service.clientName }}</span>
                </div>
                <div class="flex justify-between border-b border-gray-100 pb-2">
                    <span class="text-gray-500">Fecha</span>
                    <span class="font-medium text-gray-900 capitalize">{{ formatDate(service.scheduledDate) }}</span>
                </div>
                <div v-if="service.scheduledTime" class="flex justify-between border-b border-gray-100 pb-2">
                    <span class="text-gray-500">Hora</span>
                    <span class="font-medium text-gray-900">{{ formatTime(service.scheduledTime) }}</span>
                </div>
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <SecondaryButton @click="emit('close')">Cerrar</SecondaryButton>
                <PrimaryButton @click="goToAttention">Ver Atención Completa</PrimaryButton>
            </div>
        </div>
    </Modal>
</template>
