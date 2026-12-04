<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import DangerButton from '@/Components/DangerButton.vue';
import InputLabel from '@/Components/InputLabel.vue';
import InputError from '@/Components/InputError.vue';
import TextInput from '@/Components/TextInput.vue';
import Modal from '@/Components/Modal.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref, computed } from 'vue';

const props = defineProps({
    attention: Object,
    services: Array,
    employees: Array,
    additives: Array,
    discounts: Array,
    paymentMethods: Array,
});

const serviceOptions = computed(() => props.services.map(s => ({ value: s.id, label: `${s.name} — ${fmt(s.base_price)}` })));
const employeeOptions = computed(() => props.employees.map(e => ({ value: e.id, label: e.name })));
const paymentMethodOptions = computed(() => props.paymentMethods.map(pm => ({ value: pm.id, label: pm.name })));
const additiveOptions = computed(() => props.additives.map(a => ({ value: a.id, label: a.default_price ? `${a.name} (${fmt(a.default_price)})` : a.name })));
const discountOptions = computed(() => props.discounts.map(d => ({ value: d.id, label: d.type === 'percentage' ? `${d.name} (${d.value}%)` : `${d.name} (${fmt(d.value)})` })));

const statusLabels = { reserved: 'Reservada', in_progress: 'En Atención', closed: 'Cerrada', paid: 'Pagada', cancelled: 'Cancelada' };
const statusColors = { reserved: 'bg-yellow-100 text-yellow-800', in_progress: 'bg-blue-100 text-blue-800', closed: 'bg-orange-100 text-orange-800', paid: 'bg-green-100 text-green-800', cancelled: 'bg-gray-200 text-gray-700' };

// Returns to the calendar on the month this attention belongs to.
// The date is sliced from the raw ISO string instead of parsed as a Date,
// because `new Date('2026-07-01T00:00:00Z')` shifts to June in UTC-negative
// timezones and would open the wrong month.
const calendarUrl = computed(() => {
    const rawDate = props.attention.scheduled_date;

    if (!rawDate) {
        return route('admin.attentions.index');
    }

    const [year, month] = rawDate.slice(0, 7).split('-');

    return route('admin.attentions.index', { year: Number(year), month: Number(month) });
});

const showAddService = ref(false);
const showAddPayment = ref(false);
const showAddAdditive = ref(null);
const showAddDiscount = ref(null);
const editingService = ref(null);

const addServiceForm = useForm({ service_id: '', employee_id: '', estimated_price: '' });
const addPaymentForm = useForm({ payment_method_id: '', amount: '', reference: '', notes: '' });
const addAdditiveForm = useForm({ additive_id: '', price: '' });
const addDiscountForm = useForm({ discount_id: '', amount: '', reason: '' });
const editServiceForm = useForm({ final_price: '', description: '' });
const cancelForm = useForm({ reason: '' });
const showCancelModal = ref(false);

function fmt(val) { return '$' + Number(val || 0).toLocaleString('es-CO'); }

function serviceSubtotal(s) {
    const fp = Number(s.final_price || 0);
    const addons = (s.additives || []).reduce((a, b) => a + Number(b.price), 0);
    const discs = (s.discounts || []).reduce((a, b) => a + Number(b.amount), 0);
    return fp + addons - discs;
}

const totalPaid = computed(() => (props.attention.payments || []).reduce((a, b) => a + Number(b.amount), 0));
const balance = computed(() => Number(props.attention.final_total || 0) - totalPaid.value);

function submitAddService() {
    addServiceForm.post(route('admin.attentions.services.store', props.attention.id), {
        onSuccess: () => { showAddService.value = false; addServiceForm.reset(); },
    });
}

function submitAddPayment() {
    addPaymentForm.post(route('admin.attentions.payments.store', props.attention.id), {
        onSuccess: () => { showAddPayment.value = false; addPaymentForm.reset(); },
    });
}

function submitAddAdditive(attentionServiceId) {
    addAdditiveForm.post(route('admin.attentions.services.store', props.attention.id) + '/' + attentionServiceId + '/additives', {
        onSuccess: () => { showAddAdditive.value = null; addAdditiveForm.reset(); },
    });
}

function submitAddDiscount(attentionServiceId) {
    addDiscountForm.post(route('admin.attentions.services.store', props.attention.id) + '/' + attentionServiceId + '/discounts', {
        onSuccess: () => { showAddDiscount.value = null; addDiscountForm.reset(); },
    });
}

function openEditService(service) {
    editingService.value = service;
    editServiceForm.final_price = service.final_price || service.estimated_price;
    editServiceForm.description = service.description || '';
}

function submitEditService() {
    editServiceForm.patch(route('admin.attentions.services.update', [props.attention.id, editingService.value.id]), {
        onSuccess: () => { editingService.value = null; },
    });
}

function startAttention() {
    router.post(route('admin.attentions.start', props.attention.id));
}

function closeAttention() {
    router.post(route('admin.attentions.close', props.attention.id));
}

function markPaid() {
    router.post(route('admin.attentions.pay', props.attention.id));
}

function deletePayment(paymentId) {
    router.delete(route('admin.attentions.payments.destroy', [props.attention.id, paymentId]));
}

function deleteAdditive(asId, additiveId) {
    router.delete(route('admin.attentions.services.destroy', props.attention.id) + '/' + asId + '/additives/' + additiveId);
}

function deleteDiscount(asId, discountId) {
    router.delete(route('admin.attentions.services.destroy', props.attention.id) + '/' + asId + '/discounts/' + discountId);
}

function deleteService(asId) {
    router.delete(route('admin.attentions.services.destroy', [props.attention.id, asId]));
}

function submitCancel() {
    cancelForm.post(route('admin.attentions.cancel', props.attention.id), {
        preserveScroll: true,
        onSuccess: () => {
            showCancelModal.value = false;
            cancelForm.reset();
        },
    });
}
</script>

<template>
    <Head title="Detalle de Atención" />
    <AdminLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <h2 class="text-xl font-semibold leading-tight text-gray-800">
                    Atención #{{ attention.id }} — {{ attention.client?.name }}
                </h2>
                <div class="flex items-center gap-3">
                    <span :class="['inline-flex items-center rounded-full px-3 py-1 text-sm font-medium', statusColors[attention.status]]">
                        {{ statusLabels[attention.status] }}
                    </span>
                    <Link v-if="['reserved', 'in_progress'].includes(attention.status)" :href="route('admin.attentions.edit', attention.id)">
                        <SecondaryButton>Editar</SecondaryButton>
                    </Link>
                    <Link :href="calendarUrl">
                        <SecondaryButton>Volver al Calendario</SecondaryButton>
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <!-- Acciones de estado -->
                <div v-if="attention.status !== 'cancelled'" class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Acciones</h3>
                    <div class="flex flex-wrap gap-3">
                        <PrimaryButton v-if="attention.status === 'reserved'" @click="startAttention">
                            Iniciar Atención
                        </PrimaryButton>
                        <PrimaryButton v-if="attention.status === 'in_progress'" @click="closeAttention">
                            Cerrar Atención
                        </PrimaryButton>
                        <PrimaryButton v-if="attention.status === 'closed'" @click="markPaid">
                            Marcar como Pagada
                        </PrimaryButton>
                        <DangerButton v-if="attention.status !== 'cancelled'" @click="showCancelModal = true">
                            Cancelar Atención
                        </DangerButton>
                    </div>
                </div>

                <!-- Alerta de cancelación -->
                <div v-if="attention.status === 'cancelled'" class="bg-red-50 border-l-4 border-red-400 p-4">
                    <p class="text-sm font-medium text-red-800">Atención cancelada</p>
                    <p v-if="attention.cancelled_reason" class="text-sm text-red-700 mt-1">Motivo: {{ attention.cancelled_reason }}</p>
                    <p class="text-sm text-red-700 mt-1">
                        Cancelada {{ attention.cancelled_at ? 'el ' + new Date(attention.cancelled_at).toLocaleString('es-CO') : '' }}
                        <template v-if="attention.cancelled_by?.name">por {{ attention.cancelled_by.name }}</template>
                    </p>
                </div>

                <!-- Resumen -->
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Resumen</h3>
                    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 text-sm">
                        <div>
                            <span class="text-gray-500">Total Estimado:</span>
                            <p class="font-semibold">{{ fmt(attention.estimated_total) }}</p>
                        </div>
                        <div>
                            <span class="text-gray-500">Total Final:</span>
                            <p class="font-semibold">{{ fmt(attention.final_total) }}</p>
                        </div>
                        <div>
                            <span class="text-gray-500">Total Pagado:</span>
                            <p class="font-semibold">{{ fmt(totalPaid) }}</p>
                        </div>
                        <div>
                            <span class="text-gray-500">Saldo:</span>
                            <p class="font-semibold" :class="balance > 0 ? 'text-red-600' : 'text-green-600'">{{ fmt(balance) }}</p>
                        </div>
                    </div>
                </div>

                <!-- Servicios -->
                <div class="bg-white shadow-sm sm:rounded-lg p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-medium text-gray-900">Servicios</h3>
                        <PrimaryButton v-if="attention.status === 'in_progress'" @click="showAddService = true" class="text-xs">
                            + Agregar Servicio
                        </PrimaryButton>
                    </div>

                    <div v-for="as in attention.services" :key="as.id" class="border rounded-lg p-4 mb-4">
                        <div class="flex items-start justify-between">
                            <div>
                                <p class="font-medium text-gray-900">{{ as.service?.name }}</p>
                                <p class="text-sm text-gray-500">Empleado: {{ as.employee?.name }}</p>
                                <p class="text-sm text-gray-500">Estimado: {{ fmt(as.estimated_price) }}</p>
                                <p v-if="as.final_price !== null" class="text-sm text-gray-900 font-medium">Final: {{ fmt(as.final_price) }}</p>
                                <p v-if="as.description" class="text-sm text-orange-600 mt-1 italic">{{ as.description }}</p>
                            </div>
                            <div class="flex gap-2">
                                <button v-if="attention.status === 'in_progress'" @click="openEditService(as)" class="text-xs text-indigo-600 hover:text-indigo-900">Definir Precio Final</button>
                                <button v-if="attention.status !== 'paid' && attention.status !== 'cancelled'" @click="deleteService(as.id)" class="text-xs text-red-600 hover:text-red-900">Quitar</button>
                            </div>
                        </div>

                        <!-- Adicionales -->
                        <div v-if="as.additives?.length" class="mt-3 pl-4 border-l-2 border-gray-200">
                            <p class="text-xs font-medium text-gray-500 uppercase">Adicionales</p>
                            <div v-for="ad in as.additives" :key="ad.id" class="flex items-center justify-between text-sm">
                                <span>{{ ad.additive?.name }}: {{ fmt(ad.price) }}</span>
                                <button v-if="attention.status !== 'paid' && attention.status !== 'cancelled'" @click="deleteAdditive(as.id, ad.id)" class="text-red-400 hover:text-red-600 text-xs">x</button>
                            </div>
                            <button v-if="attention.status === 'in_progress'" @click="showAddAdditive = as.id" class="text-xs text-indigo-600 hover:text-indigo-900 mt-1">+ Agregar</button>
                        </div>
                        <div v-else-if="attention.status === 'in_progress'" class="mt-2">
                            <button @click="showAddAdditive = as.id" class="text-xs text-indigo-600 hover:text-indigo-900">+ Agregar Adicional</button>
                        </div>

                        <!-- Descuentos -->
                        <div v-if="as.discounts?.length" class="mt-2 pl-4 border-l-2 border-green-200">
                            <p class="text-xs font-medium text-gray-500 uppercase">Descuentos</p>
                            <div v-for="d in as.discounts" :key="d.id" class="flex items-center justify-between text-sm">
                                <span>{{ d.discount?.name }}: -{{ fmt(d.amount) }} <span v-if="d.reason" class="text-gray-400">({{ d.reason }})</span></span>
                                <button v-if="attention.status !== 'paid' && attention.status !== 'cancelled'" @click="deleteDiscount(as.id, d.id)" class="text-red-400 hover:text-red-600 text-xs">x</button>
                            </div>
                        </div>
                        <button v-if="attention.status === 'in_progress' && !as.discounts?.length" @click="showAddDiscount = as.id" class="text-xs text-indigo-600 hover:text-indigo-900 mt-2">+ Agregar Descuento</button>

                        <div class="mt-3 text-right font-medium text-gray-900">
                            Subtotal: {{ fmt(serviceSubtotal(as)) }}
                        </div>
                    </div>
                </div>

                <!-- Pagos -->
                <div v-if="attention.status === 'closed' || attention.status === 'paid'" class="bg-white shadow-sm sm:rounded-lg p-6">
                    <div class="flex items-center justify-between mb-4">
                        <h3 class="text-lg font-medium text-gray-900">Pagos</h3>
                        <PrimaryButton v-if="attention.status === 'closed' && balance > 0" @click="showAddPayment = true" class="text-xs">
                            + Registrar Pago
                        </PrimaryButton>
                    </div>
                    <div v-for="p in attention.payments" :key="p.id" class="flex items-center justify-between py-2 border-b last:border-0">
                        <div>
                            <span class="text-sm font-medium">{{ p.payment_method?.name }}</span>
                            <span v-if="p.reference" class="text-sm text-gray-500 ml-2">Ref: {{ p.reference }}</span>
                        </div>
                        <div class="flex items-center gap-3">
                            <span class="font-medium">{{ fmt(p.amount) }}</span>
                            <button v-if="attention.status !== 'paid'" @click="deletePayment(p.id)" class="text-red-400 hover:text-red-600 text-xs">x</button>
                        </div>
                    </div>
                    <div v-if="!attention.payments?.length" class="text-sm text-gray-500">No hay pagos registrados.</div>
                </div>

                <!-- Modal Agregar Servicio -->
                <Modal :show="showAddService" @close="showAddService = false">
                    <div class="p-6">
                        <h2 class="text-lg font-medium text-gray-900 mb-4">Agregar Servicio</h2>
                        <div class="space-y-4">
                            <SearchableSelect
                                v-model="addServiceForm.service_id"
                                :options="serviceOptions"
                                label="Servicio *"
                                placeholder="Seleccionar servicio..."
                                searchPlaceholder="Buscar servicio..."
                            />
                            <SearchableSelect
                                v-model="addServiceForm.employee_id"
                                :options="employeeOptions"
                                label="Empleado *"
                                placeholder="Seleccionar empleado..."
                                searchPlaceholder="Buscar empleado..."
                            />
                            <div>
                                <InputLabel value="Precio Estimado *" />
                                <TextInput v-model="addServiceForm.estimated_price" type="number" step="0.01" min="0" class="mt-1 block w-full" />
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <SecondaryButton @click="showAddService = false">Cancelar</SecondaryButton>
                            <PrimaryButton @click="submitAddService" :disabled="addServiceForm.processing">Agregar</PrimaryButton>
                        </div>
                    </div>
                </Modal>

                <!-- Modal Definir Precio Final -->
                <Modal :show="!!editingService" @close="editingService = null">
                    <div class="p-6">
                        <h2 class="text-lg font-medium text-gray-900 mb-4">Definir Precio Final — {{ editingService?.service?.name }}</h2>
                        <p class="text-sm text-gray-500 mb-4">Estimado: {{ fmt(editingService?.estimated_price) }}</p>
                        <div class="space-y-4">
                            <div>
                                <InputLabel value="Precio Final *" />
                                <TextInput v-model="editServiceForm.final_price" type="number" step="0.01" min="0" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <InputLabel value="Descripción (obligatoria si el precio cambia)" />
                                <textarea v-model="editServiceForm.description" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" rows="2" />
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <SecondaryButton @click="editingService = null">Cancelar</SecondaryButton>
                            <PrimaryButton @click="submitEditService" :disabled="editServiceForm.processing">Guardar</PrimaryButton>
                        </div>
                    </div>
                </Modal>

                <!-- Modal Registrar Pago -->
                <Modal :show="showAddPayment" @close="showAddPayment = false">
                    <div class="p-6">
                        <h2 class="text-lg font-medium text-gray-900 mb-4">Registrar Pago</h2>
                        <p class="text-sm text-gray-500 mb-4">Saldo pendiente: {{ fmt(balance) }}</p>
                        <div class="space-y-4">
                            <SearchableSelect
                                v-model="addPaymentForm.payment_method_id"
                                :options="paymentMethodOptions"
                                label="Medio de Pago *"
                                placeholder="Seleccionar medio..."
                                searchPlaceholder="Buscar medio..."
                            />
                            <div>
                                <InputLabel value="Monto *" />
                                <TextInput v-model="addPaymentForm.amount" type="number" step="0.01" min="0.01" :max="balance" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <InputLabel value="Referencia" />
                                <TextInput v-model="addPaymentForm.reference" type="text" class="mt-1 block w-full" />
                            </div>
                            <div>
                                <InputLabel value="Notas" />
                                <TextInput v-model="addPaymentForm.notes" type="text" class="mt-1 block w-full" />
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <SecondaryButton @click="showAddPayment = false">Cancelar</SecondaryButton>
                            <PrimaryButton @click="submitAddPayment" :disabled="addPaymentForm.processing">Registrar</PrimaryButton>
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

                <!-- Modal Cancelar Atención -->
                <Modal :show="showCancelModal" @close="showCancelModal = false">
                    <div class="p-6">
                        <h2 class="text-lg font-medium text-gray-900 mb-4">Cancelar Atención #{{ attention.id }}</h2>
                        <p class="text-sm text-gray-500 mb-4">
                            La atención pasará a estado <strong>Cancelada</strong> y liberará el bloqueo de tiempo del empleado.
                            Los pagos registrados se conservan; si la atención estaba cerrada o pagada, las comisiones quedan en cero.
                            Esta acción no se puede deshacer.
                        </p>
                        <div class="space-y-4">
                            <div>
                                <InputLabel for="cancel_reason" value="Motivo de cancelación *" />
                                <textarea id="cancel_reason" v-model="cancelForm.reason" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" rows="3" placeholder="Ej: el cliente no asistió..." />
                                <InputError :message="cancelForm.errors.reason" class="mt-2" />
                            </div>
                        </div>
                        <div class="mt-6 flex justify-end gap-3">
                            <SecondaryButton @click="showCancelModal = false">Volver</SecondaryButton>
                            <DangerButton @click="submitCancel" :disabled="cancelForm.processing">Cancelar Atención</DangerButton>
                        </div>
                    </div>
                </Modal>
            </div>
        </div>
    </AdminLayout>
</template>
