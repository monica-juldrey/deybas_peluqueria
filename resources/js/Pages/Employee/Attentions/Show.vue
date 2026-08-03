<script setup>
import EmployeeLayout from '@/Layouts/EmployeeLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import Modal from '@/Components/Modal.vue';
import InputError from '@/Components/InputError.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const page = usePage();

const props = defineProps({
    attention: Object,
    myServiceIds: Array,
    additives: Array,
    discounts: Array,
});

const additiveOptions = computed(() => props.additives.map(a => ({ value: a.id, label: a.default_price ? `${a.name} (${fmt(a.default_price)})` : a.name })));
const discountOptions = computed(() => props.discounts.map(d => ({ value: d.id, label: d.type === 'percentage' ? `${d.name} (${d.value}%)` : `${d.name} (${fmt(d.value)})` })));

const validationErrors = computed(() => {
    const errors = page.props.errors || {};
    const grouped = {};
    for (const [key, msg] of Object.entries(errors)) {
        const match = key.match(/^servicio_(\d+)_(.+)$/);
        if (match) {
            const serviceId = Number(match[1]);
            if (!grouped[serviceId]) grouped[serviceId] = {};
            grouped[serviceId][match[2]] = msg;
        }
    }
    return grouped;
});

const statusLabels = { reserved: 'Reservada', in_progress: 'En Atención', closed: 'Cerrada', paid: 'Pagada', cancelled: 'Cancelada' };
const statusColors = {
    reserved: 'bg-yellow-100 text-yellow-800',
    in_progress: 'bg-blue-100 text-blue-800',
    closed: 'bg-orange-100 text-orange-800',
    paid: 'bg-green-100 text-green-800',
    cancelled: 'bg-gray-200 text-gray-700',
};

const editingService = ref(null);
const showAddAdditive = ref(null);
const showAddDiscount = ref(null);

const editServiceForm = useForm({ final_price: '', description: '', duration_minutes: '' });
const addAdditiveForm = useForm({ additive_id: '', price: '' });
const addDiscountForm = useForm({ discount_id: '', amount: '', reason: '' });

function fmt(val) { return '$' + Number(val || 0).toLocaleString('es-CO'); }

function isMyService(as) { return props.myServiceIds.includes(as.id); }

function serviceSubtotal(s) {
    const fp = Number(s.final_price || 0);
    const addons = (s.additives || []).reduce((a, b) => a + Number(b.price), 0);
    const discs = (s.discounts || []).reduce((a, b) => a + Number(b.amount), 0);
    return fp + addons - discs;
}

function openEditService(service) {
    editingService.value = service;
    editServiceForm.final_price = service.final_price || service.estimated_price;
    editServiceForm.description = service.description || '';
    editServiceForm.duration_minutes = service.duration_minutes || '';
}

function openEditDuration(service) {
    editingService.value = service;
    editServiceForm.duration_minutes = service.duration_minutes || '';
    editServiceForm.final_price = service.final_price || service.estimated_price;
    editServiceForm.description = service.description || '';
}

function submitEditService() {
    editServiceForm.patch(
        route('employee.attentions.services.update', [props.attention.id, editingService.value.id]),
        { onSuccess: () => { editingService.value = null; } }
    );
}

function submitAddAdditive(attentionServiceId) {
    addAdditiveForm.post(
        route('employee.attentions.services.storeAdditive', [props.attention.id, attentionServiceId]),
        { onSuccess: () => { showAddAdditive.value = null; addAdditiveForm.reset(); } }
    );
}

function submitAddDiscount(attentionServiceId) {
    addDiscountForm.post(
        route('employee.attentions.services.storeDiscount', [props.attention.id, attentionServiceId]),
        { onSuccess: () => { showAddDiscount.value = null; addDiscountForm.reset(); } }
    );
}

function deleteAdditive(asId, additiveId) {
    router.delete(route('employee.attentions.services.destroyAdditive', [props.attention.id, asId, additiveId]));
}

function deleteDiscount(asId, discountId) {
    router.delete(route('employee.attentions.services.destroyDiscount', [props.attention.id, asId, discountId]));
}

function startAttention() {
    router.post(route('employee.attentions.start', props.attention.id));
}

function closeAttention() {
    router.post(route('employee.attentions.close', props.attention.id));
}
</script>

<template>
    <Head title="Detalle de Atención" />
    <EmployeeLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    Atención #{{ attention.id }} — {{ attention.client?.name }}
                </h2>
                <span :class="['inline-flex items-center rounded-full px-3 py-1 text-sm font-medium', statusColors[attention.status]]">
                    {{ statusLabels[attention.status] }}
                </span>
            </div>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <!-- Acciones de estado -->
                <div v-if="attention.status === 'reserved' || attention.status === 'in_progress'" class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Acciones</h3>
                    <div class="flex flex-wrap gap-3">
                        <PrimaryButton v-if="attention.status === 'reserved'" @click="startAttention">
                            Iniciar Atención
                        </PrimaryButton>
                        <PrimaryButton v-if="attention.status === 'in_progress'" @click="closeAttention">
                            Cerrar Atención
                        </PrimaryButton>
                    </div>
                </div>

                <!-- Resumen -->
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Resumen</h3>
                    <div class="grid grid-cols-2 gap-4 text-sm">
                        <div>
                            <span class="text-gray-500">Total Estimado:</span>
                            <p class="font-semibold">{{ fmt(attention.estimated_total) }}</p>
                        </div>
                        <div>
                            <span class="text-gray-500">Total Final:</span>
                            <p class="font-semibold">{{ fmt(attention.final_total) }}</p>
                        </div>
                    </div>
                </div>

                <!-- Servicios -->
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Servicios Asignados</h3>

                    <div v-for="as in attention.services" :key="as.id" class="border rounded-lg p-4 mb-4">
                        <div v-if="validationErrors[as.id]" class="bg-red-50 border border-red-200 rounded mb-3 p-2">
                            <p v-for="(msg, field) in validationErrors[as.id]" :key="field" class="text-sm text-red-600">{{ msg }}</p>
                        </div>
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="font-medium text-gray-900">{{ as.service?.name }}</p>
                                <p class="text-sm text-gray-500">Estimado: {{ fmt(as.estimated_price) }}</p>
                                <p v-if="as.final_price !== null" class="text-sm text-gray-900 font-medium">Final: {{ fmt(as.final_price) }}</p>
                                <p class="text-sm text-gray-500">Duración: {{ as.duration_minutes || '—' }} min</p>
                                <p v-if="as.description" class="text-sm text-orange-600 mt-1 italic">{{ as.description }}</p>
                            </div>
                            <div v-if="isMyService(as)" class="flex flex-col items-end gap-1">
                                <button v-if="attention.status === 'reserved'" @click="openEditDuration(as)" class="text-xs text-indigo-600 hover:text-indigo-900">
                                    Editar Duración
                                </button>
                                <button v-if="attention.status === 'in_progress'" @click="openEditService(as)" class="text-xs text-indigo-600 hover:text-indigo-900">
                                    Definir Precio Final
                                </button>
                            </div>
                        </div>

                        <!-- Adicionales -->
                        <div v-if="as.additives?.length" class="mt-3 pl-4 border-l-2 border-gray-200">
                            <p class="text-xs font-medium text-gray-500 uppercase">Adicionales</p>
                            <div v-for="ad in as.additives" :key="ad.id" class="flex items-center justify-between text-sm">
                                <span>{{ ad.additive?.name }}: {{ fmt(ad.price) }}</span>
                                <button v-if="isMyService(as) && attention.status !== 'paid'" @click="deleteAdditive(as.id, ad.id)" class="text-red-400 hover:text-red-600 text-xs">x</button>
                            </div>
                            <button v-if="isMyService(as) && attention.status === 'in_progress'" @click="showAddAdditive = as.id" class="text-xs text-indigo-600 hover:text-indigo-900 mt-1">+ Agregar</button>
                        </div>
                        <div v-else-if="isMyService(as) && attention.status === 'in_progress'" class="mt-2">
                            <button @click="showAddAdditive = as.id" class="text-xs text-indigo-600 hover:text-indigo-900">+ Agregar Adicional</button>
                        </div>

                        <!-- Descuentos -->
                        <div v-if="as.discounts?.length" class="mt-2 pl-4 border-l-2 border-green-200">
                            <p class="text-xs font-medium text-gray-500 uppercase">Descuentos</p>
                            <div v-for="d in as.discounts" :key="d.id" class="flex items-center justify-between text-sm">
                                <span>{{ d.discount?.name }}: -{{ fmt(d.amount) }} <span v-if="d.reason" class="text-gray-400">({{ d.reason }})</span></span>
                                <button v-if="isMyService(as) && attention.status !== 'paid'" @click="deleteDiscount(as.id, d.id)" class="text-red-400 hover:text-red-600 text-xs">x</button>
                            </div>
                        </div>
                        <button v-if="isMyService(as) && attention.status === 'in_progress' && !as.discounts?.length" @click="showAddDiscount = as.id" class="text-xs text-indigo-600 hover:text-indigo-900 mt-2">+ Agregar Descuento</button>

                        <div class="mt-3 text-right font-medium text-gray-900">
                            Subtotal: {{ fmt(serviceSubtotal(as)) }}
                        </div>
                    </div>

                    <div v-if="attention.services?.length === 0" class="text-sm text-gray-500">No hay servicios en esta atención.</div>
                </div>

                <!-- Modal Definir Precio / Duración -->
                <Modal :show="!!editingService" @close="editingService = null">
                    <div class="p-6">
                        <h2 class="text-lg font-medium text-gray-900 mb-4">
                            {{ attention.status === 'reserved' ? 'Editar Duración' : 'Definir Precio Final' }} — {{ editingService?.service?.name }}
                        </h2>
                        <p class="text-sm text-gray-500 mb-4">Estimado: {{ fmt(editingService?.estimated_price) }}</p>
                        <div class="space-y-4">
                            <div v-if="attention.status === 'reserved'">
                                <InputLabel value="Duración (minutos) *" />
                                <TextInput v-model="editServiceForm.duration_minutes" type="number" step="5" min="5" class="mt-1 block w-full" />
                                <InputError :message="editServiceForm.errors.duration_minutes" class="mt-2" />
                            </div>
                            <div v-else>
                                <div>
                                    <InputLabel value="Precio Final *" />
                                    <TextInput v-model="editServiceForm.final_price" type="number" step="0.01" min="0" class="mt-1 block w-full" />
                                    <InputError :message="editServiceForm.errors.final_price" class="mt-2" />
                                </div>
                                <div>
                                    <InputLabel value="Descripción (obligatoria si el precio cambia)" />
                                    <textarea v-model="editServiceForm.description" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" rows="2" />
                                    <InputError :message="editServiceForm.errors.description" class="mt-2" />
                                </div>
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <SecondaryButton @click="editingService = null">Cancelar</SecondaryButton>
                            <PrimaryButton @click="submitEditService" :disabled="editServiceForm.processing">Guardar</PrimaryButton>
                        </div>
                    </div>
                </Modal>

                <!-- Modal Agregar Adicional -->
                <Modal :show="!!showAddAdditive" @close="showAddAdditive = null">
                    <div class="p-6">
                        <h2 class="text-lg font-medium text-gray-900 mb-4">Agregar Adicional</h2>
                        <div class="space-y-4">
                            <SearchableSelect
                                v-model="addAdditiveForm.additive_id"
                                :options="additiveOptions"
                                label="Adicional *"
                                placeholder="Seleccionar adicional..."
                                searchPlaceholder="Buscar adicional..."
                            />
                            <div>
                                <InputLabel value="Precio *" />
                                <TextInput v-model="addAdditiveForm.price" type="number" step="0.01" min="0" class="mt-1 block w-full" />
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <SecondaryButton @click="showAddAdditive = null">Cancelar</SecondaryButton>
                            <PrimaryButton @click="submitAddAdditive(showAddAdditive)" :disabled="addAdditiveForm.processing">Agregar</PrimaryButton>
                        </div>
                    </div>
                </Modal>

                <!-- Modal Agregar Descuento -->
                <Modal :show="!!showAddDiscount" @close="showAddDiscount = null">
                    <div class="p-6">
                        <h2 class="text-lg font-medium text-gray-900 mb-4">Agregar Descuento</h2>
                        <div class="space-y-4">
                            <SearchableSelect
                                v-model="addDiscountForm.discount_id"
                                :options="discountOptions"
                                label="Descuento *"
                                placeholder="Seleccionar descuento..."
                                searchPlaceholder="Buscar descuento..."
                            />
                            <div>
                                <InputLabel value="Monto *" />
                                <TextInput v-model="addDiscountForm.amount" type="number" step="0.01" min="0" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <InputLabel value="Motivo" />
                                <TextInput v-model="addDiscountForm.reason" type="text" class="mt-1 block w-full" />
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <SecondaryButton @click="showAddDiscount = null">Cancelar</SecondaryButton>
                            <PrimaryButton @click="submitAddDiscount(showAddDiscount)" :disabled="addDiscountForm.processing">Agregar</PrimaryButton>
                        </div>
                    </div>
                </Modal>
            </div>
        </div>
    </EmployeeLayout>
</template>
