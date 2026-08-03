<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';

defineProps({
    // An Inertia useForm instance, mutated in place by the fields below.
    form: { type: Object, required: true },
    employees: { type: Array, required: true },
    // Locked once a settlement has deducted against this loan: reassigning it
    // would credit the deductions to someone who never received the money.
    lockEmployee: { type: Boolean, default: false },
    // Already deducted, so the amount cannot be lowered past it.
    deducted: { type: Number, default: 0 },
});
</script>

<template>
    <div class="space-y-4">
        <div>
            <InputLabel for="employee_id" value="Empleado *" />
            <select
                id="employee_id"
                v-model="form.employee_id"
                :disabled="lockEmployee"
                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 disabled:bg-gray-100 disabled:text-gray-500"
            >
                <option :value="null" disabled>Seleccione un empleado</option>
                <option v-for="emp in employees" :key="emp.id" :value="emp.id">{{ emp.name }}</option>
            </select>
            <p v-if="lockEmployee" class="mt-1 text-xs text-gray-500">
                No se puede cambiar: este préstamo ya tiene descuentos aplicados en liquidaciones.
            </p>
            <InputError :message="form.errors.employee_id" class="mt-2" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <InputLabel for="amount" value="Monto prestado *" />
                <TextInput id="amount" v-model="form.amount" type="number" step="0.01" min="0" class="mt-1 block w-full" />
                <p v-if="deducted > 0" class="mt-1 text-xs text-gray-500">
                    Ya descontado: {{ deducted.toLocaleString('es-CO') }}. El monto no puede ser menor a esa cifra.
                </p>
                <InputError :message="form.errors.amount" class="mt-2" />
            </div>
            <div>
                <InputLabel for="loan_date" value="Fecha del préstamo *" />
                <TextInput id="loan_date" v-model="form.loan_date" type="date" class="mt-1 block w-full" />
                <InputError :message="form.errors.loan_date" class="mt-2" />
            </div>
        </div>

        <div>
            <InputLabel for="description" value="Descripción" />
            <TextInput
                id="description"
                v-model="form.description"
                type="text"
                class="mt-1 block w-full"
                placeholder="Ej: adelanto de quincena, emergencia médica"
            />
            <InputError :message="form.errors.description" class="mt-2" />
        </div>
    </div>
</template>
