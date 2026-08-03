<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import Modal from '@/Components/Modal.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import SecondaryButton from '@/Components/SecondaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    employees: Array,
    filters: Object,
    services: Array,
    summary: Object,
    loans: Array,
    history: Array,
});

const employeeId = ref(props.filters?.employee_id ?? '');
const from = ref(props.filters?.from ?? '');
const to = ref(props.filters?.to ?? '');

const percentage = ref(props.summary?.default_percentage ?? 50);
const deduction = ref(0);
const paymentDate = ref(new Date().toISOString().substring(0, 10));
const notes = ref('');

const confirming = ref(false);

const form = useForm({});

function loadPeriod() {
    router.get(
        route('admin.payroll.index'),
        {
            employee_id: employeeId.value || undefined,
            from: from.value || undefined,
            to: to.value || undefined,
        },
        { preserveState: true, replace: true },
    );
}

const totalInvoiced = computed(() => Number(props.summary?.total_invoiced ?? 0));
const outstandingDebt = computed(() => Number(props.summary?.outstanding_debt ?? 0));

const commission = computed(() => round2((totalInvoiced.value * Number(percentage.value || 0)) / 100));

// Never more than is owed, never more than the commission being paid: the same
// formula the server enforces under the loan row lock.
const maxDeduction = computed(() => round2(Math.min(commission.value, outstandingDebt.value)));

const appliedDeduction = computed(() =>
    round2(Math.min(Math.max(Number(deduction.value || 0), 0), maxDeduction.value)),
);

const netToPay = computed(() => round2(Math.max(0, commission.value - appliedDeduction.value)));

const deductionExceedsCap = computed(() => Number(deduction.value || 0) > maxDeduction.value + 0.001);

const canSettle = computed(
    () => Number(props.summary?.count ?? 0) > 0 && !deductionExceedsCap.value && !form.processing,
);

function round2(value) {
    return Math.round((Number(value) + Number.EPSILON) * 100) / 100;
}

function useMaxDeduction() {
    deduction.value = maxDeduction.value;
}

function submit() {
    form
        .transform(() => ({
            employee_id: employeeId.value,
            period_start: from.value,
            period_end: to.value,
            percentage: percentage.value,
            loan_deduction: appliedDeduction.value,
            payment_date: paymentDate.value,
            notes: notes.value,
        }))
        .post(route('admin.payroll.store'), {
            preserveScroll: true,
            onSuccess: () => {
                confirming.value = false;
                deduction.value = 0;
                notes.value = '';
            },
        });
}

function formatCurrency(value) {
    return '$' + Number(value || 0).toLocaleString('es-CO');
}

function formatDate(value) {
    if (!value) return '—';
    return new Date(value.substring(0, 10) + 'T12:00:00').toLocaleDateString('es-CO');
}
</script>

<template>
    <Head title="Quincena" />

    <AdminLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">Pago de quincena</h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl space-y-6 sm:px-6 lg:px-8">
                <!-- Period selection -->
                <div class="rounded-lg bg-white p-6 shadow-sm">
                    <div class="grid gap-4 sm:grid-cols-4">
                        <div>
                            <InputLabel value="Empleado" />
                            <select
                                v-model="employeeId"
                                @change="loadPeriod"
                                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm"
                            >
                                <option value="">Seleccione…</option>
                                <option v-for="emp in employees" :key="emp.id" :value="emp.id">{{ emp.name }}</option>
                            </select>
                        </div>
                        <div>
                            <InputLabel value="Desde" />
                            <TextInput v-model="from" type="date" class="mt-1 block w-full" @change="loadPeriod" />
                        </div>
                        <div>
                            <InputLabel value="Hasta" />
                            <TextInput v-model="to" type="date" class="mt-1 block w-full" @change="loadPeriod" />
                        </div>
                        <div class="flex items-end">
                            <SecondaryButton @click="loadPeriod" class="w-full justify-center">Cargar periodo</SecondaryButton>
                        </div>
                    </div>
                </div>

                <div v-if="!employeeId" class="rounded-lg bg-white p-6 text-sm text-gray-500 shadow-sm">
                    Seleccione un empleado y un rango de fechas para calcular la quincena.
                </div>

                <template v-else>
                    <!-- Eligible services. No checkboxes: the settlement always
                         covers the whole eligible set, so offering a selection
                         would imply a choice the server does not honour. -->
                    <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                        <div class="border-b border-gray-200 px-6 py-4">
                            <h3 class="text-sm font-semibold text-gray-900">Servicios realizados en el periodo</h3>
                            <p class="mt-1 text-xs text-gray-500">
                                Se liquidarán <strong>los {{ summary.count }} servicios</strong> del periodo.
                                Solo entran atenciones cerradas o pagadas que no se hayan liquidado antes.
                            </p>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Fecha</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Cliente</th>
                                        <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500">Servicio</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Precio</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Adicionales</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Descuentos</th>
                                        <th class="px-6 py-3 text-right text-xs font-medium uppercase tracking-wider text-gray-500">Subtotal</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 bg-white">
                                    <tr v-for="service in services" :key="service.id">
                                        <td class="whitespace-nowrap px-6 py-3 text-sm text-gray-600">{{ formatDate(service.date) }}</td>
                                        <td class="whitespace-nowrap px-6 py-3 text-sm text-gray-900">{{ service.client || '—' }}</td>
                                        <td class="whitespace-nowrap px-6 py-3 text-sm text-gray-600">{{ service.service || '—' }}</td>
                                        <td class="whitespace-nowrap px-6 py-3 text-right text-sm text-gray-600">{{ formatCurrency(service.final_price) }}</td>
                                        <td class="whitespace-nowrap px-6 py-3 text-right text-sm text-gray-600">{{ formatCurrency(service.additives) }}</td>
                                        <td class="whitespace-nowrap px-6 py-3 text-right text-sm text-gray-600">−{{ formatCurrency(service.discounts) }}</td>
                                        <td class="whitespace-nowrap px-6 py-3 text-right text-sm font-medium text-gray-900">{{ formatCurrency(service.subtotal) }}</td>
                                    </tr>
                                    <tr v-if="services.length === 0">
                                        <td colspan="7" class="px-6 py-4 text-center text-sm text-gray-500">
                                            No hay servicios liquidables en este periodo.
                                        </td>
                                    </tr>
                                </tbody>
                                <tfoot v-if="services.length" class="bg-gray-50">
                                    <tr>
                                        <td colspan="6" class="px-6 py-3 text-right text-sm font-semibold text-gray-700">Total facturado</td>
                                        <td class="whitespace-nowrap px-6 py-3 text-right text-sm font-bold text-gray-900">{{ formatCurrency(totalInvoiced) }}</td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                    </div>

                    <!-- Settlement -->
                    <div class="grid gap-6 lg:grid-cols-3">
                        <div class="space-y-4 lg:col-span-2">
                            <div class="rounded-lg bg-white p-6 shadow-sm">
                                <h3 class="text-sm font-semibold text-gray-900">Cálculo</h3>

                                <div class="mt-4 grid gap-4 sm:grid-cols-2">
                                    <div>
                                        <InputLabel value="Porcentaje a pagar (%) *" />
                                        <TextInput v-model="percentage" type="number" step="0.01" min="0" max="100" class="mt-1 block w-full" />
                                        <InputError :message="form.errors.percentage" class="mt-2" />
                                    </div>
                                    <div>
                                        <InputLabel value="Fecha de pago" />
                                        <TextInput v-model="paymentDate" type="date" class="mt-1 block w-full" />
                                        <InputError :message="form.errors.payment_date" class="mt-2" />
                                    </div>
                                </div>

                                <div class="mt-6 border-t border-gray-200 pt-4">
                                    <div class="flex items-center justify-between text-sm">
                                        <span class="text-gray-600">Total facturado</span>
                                        <span class="font-medium text-gray-900">{{ formatCurrency(totalInvoiced) }}</span>
                                    </div>
                                    <div class="mt-2 flex items-center justify-between text-sm">
                                        <span class="text-gray-600">Comisión ({{ percentage }}%)</span>
                                        <span class="font-medium text-gray-900">{{ formatCurrency(commission) }}</span>
                                    </div>
                                </div>

                                <div class="mt-6 rounded-md border border-amber-200 bg-amber-50 p-4">
                                    <div class="flex items-center justify-between text-sm">
                                        <span class="font-medium text-amber-900">Deuda pendiente del empleado</span>
                                        <span class="font-semibold text-amber-900">{{ formatCurrency(outstandingDebt) }}</span>
                                    </div>

                                    <div class="mt-3">
                                        <InputLabel value="Valor a descontar" />
                                        <div class="mt-1 flex gap-2">
                                            <TextInput v-model="deduction" type="number" step="0.01" min="0" :max="maxDeduction" class="block w-full" />
                                            <SecondaryButton @click="useMaxDeduction" :disabled="maxDeduction <= 0">Máximo</SecondaryButton>
                                        </div>
                                        <p class="mt-1 text-xs text-amber-800">
                                            Máximo descontable: {{ formatCurrency(maxDeduction) }}
                                            (lo menor entre la deuda y la comisión).
                                            Se abona del préstamo más antiguo al más reciente.
                                        </p>
                                        <p v-if="deductionExceedsCap" class="mt-1 text-xs font-medium text-red-600">
                                            El valor supera el máximo descontable.
                                        </p>
                                        <InputError :message="form.errors.loan_deduction" class="mt-2" />
                                    </div>
                                </div>

                                <div class="mt-6">
                                    <InputLabel value="Notas" />
                                    <TextInput v-model="notes" type="text" class="mt-1 block w-full" placeholder="Opcional" />
                                    <InputError :message="form.errors.notes" class="mt-2" />
                                </div>

                                <div class="mt-6 flex items-center justify-between rounded-md bg-gray-900 px-4 py-3">
                                    <span class="text-sm font-medium text-gray-200">Total a pagar</span>
                                    <span class="text-xl font-bold text-white">{{ formatCurrency(netToPay) }}</span>
                                </div>

                                <div class="mt-4 flex justify-end">
                                    <PrimaryButton :disabled="!canSettle" @click="confirming = true">
                                        Registrar liquidación
                                    </PrimaryButton>
                                </div>
                            </div>
                        </div>

                        <!-- Loans breakdown -->
                        <div class="space-y-4">
                            <div class="rounded-lg bg-white p-6 shadow-sm">
                                <h3 class="text-sm font-semibold text-gray-900">Préstamos pendientes</h3>
                                <ul v-if="loans.length" class="mt-3 space-y-3">
                                    <li v-for="loan in loans" :key="loan.id" class="text-sm">
                                        <div class="flex items-center justify-between">
                                            <span class="text-gray-600">{{ formatDate(loan.loan_date) }}</span>
                                            <span class="font-medium text-gray-900">{{ formatCurrency(loan.balance) }}</span>
                                        </div>
                                        <p v-if="loan.description" class="text-xs text-gray-500">{{ loan.description }}</p>
                                    </li>
                                </ul>
                                <p v-else class="mt-3 text-sm text-gray-500">Sin deudas pendientes.</p>
                            </div>

                            <div class="rounded-lg bg-white p-6 shadow-sm">
                                <h3 class="text-sm font-semibold text-gray-900">Últimas liquidaciones</h3>
                                <ul v-if="history.length" class="mt-3 space-y-3">
                                    <li v-for="payment in history" :key="payment.id" class="text-sm">
                                        <div class="flex items-center justify-between">
                                            <span class="text-gray-600">
                                                {{ formatDate(payment.date_from) }} — {{ formatDate(payment.date_to) }}
                                            </span>
                                            <span class="font-medium text-gray-900">{{ formatCurrency(payment.net_paid) }}</span>
                                        </div>
                                        <p class="text-xs text-gray-500">
                                            {{ payment.percentage }}% de {{ formatCurrency(payment.total_invoiced) }}
                                            <span v-if="Number(payment.loan_deduction) > 0">
                                                · descuento {{ formatCurrency(payment.loan_deduction) }}
                                            </span>
                                        </p>
                                    </li>
                                </ul>
                                <p v-else class="mt-3 text-sm text-gray-500">Sin liquidaciones registradas.</p>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <Modal :show="confirming" @close="confirming = false">
            <div class="p-6">
                <h2 class="text-lg font-medium text-gray-900">Confirmar liquidación</h2>
                <p class="mt-1 text-sm text-gray-600">
                    Se liquidarán {{ summary.count }} servicio(s) del periodo
                    {{ formatDate(from) }} — {{ formatDate(to) }}. Los servicios quedarán marcados como
                    pagados y no volverán a aparecer en otra quincena.
                </p>

                <dl class="mt-4 space-y-2 rounded-md bg-gray-50 p-4 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-gray-600">Total facturado</dt>
                        <dd class="font-medium text-gray-900">{{ formatCurrency(totalInvoiced) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-600">Comisión ({{ percentage }}%)</dt>
                        <dd class="font-medium text-gray-900">{{ formatCurrency(commission) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-600">Descuento de deuda</dt>
                        <dd class="font-medium text-gray-900">−{{ formatCurrency(appliedDeduction) }}</dd>
                    </div>
                    <div class="flex justify-between border-t border-gray-200 pt-2">
                        <dt class="font-semibold text-gray-900">Total a pagar</dt>
                        <dd class="font-bold text-gray-900">{{ formatCurrency(netToPay) }}</dd>
                    </div>
                </dl>

                <div class="mt-6 flex justify-end">
                    <SecondaryButton @click="confirming = false" class="me-3">Volver</SecondaryButton>
                    <PrimaryButton :disabled="form.processing" @click="submit">Confirmar y registrar</PrimaryButton>
                </div>
            </div>
        </Modal>
    </AdminLayout>
</template>
