<script setup>
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import { computed } from 'vue';

const props = defineProps({
    // An Inertia useForm instance, mutated in place by the fields below.
    form: { type: Object, required: true },
    employees: { type: Array, required: true },
});

// Full-day is not a stored column: it is the absence of a time window, exactly
// as BlockService reads it. Deriving the toggle from the times keeps the two in
// sync with no third source of truth.
const isFullDay = computed(() => !props.form.start_time && !props.form.end_time);

function setFullDay(value) {
    if (value) {
        props.form.start_time = null;
        props.form.end_time = null;
    } else {
        props.form.start_time = '09:00';
        props.form.end_time = '13:00';
    }
}
</script>

<template>
    <div class="space-y-4">
        <div>
            <InputLabel for="employee_id" value="Empleado *" />
            <select
                id="employee_id"
                v-model="form.employee_id"
                class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500"
            >
                <option :value="null" disabled>Seleccione un empleado</option>
                <option v-for="emp in employees" :key="emp.id" :value="emp.id">{{ emp.name }}</option>
            </select>
            <InputError :message="form.errors.employee_id" class="mt-2" />
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <InputLabel for="date_from" value="Desde *" />
                <TextInput id="date_from" v-model="form.date_from" type="date" class="mt-1 block w-full" />
                <InputError :message="form.errors.date_from" class="mt-2" />
            </div>
            <div>
                <InputLabel for="date_to" value="Hasta *" />
                <TextInput id="date_to" v-model="form.date_to" type="date" class="mt-1 block w-full" />
                <InputError :message="form.errors.date_to" class="mt-2" />
            </div>
        </div>

        <div class="rounded-md border border-gray-200 p-4">
            <label class="inline-flex items-center gap-2 text-sm font-medium text-gray-700">
                <input
                    type="checkbox"
                    :checked="isFullDay"
                    @change="setFullDay($event.target.checked)"
                    class="rounded border-gray-300"
                />
                Bloquear el día completo
            </label>
            <p class="mt-1 text-xs text-gray-500">
                Si el rango abarca varios días, el horario indicado se aplica a cada uno de esos días.
            </p>

            <div v-if="!isFullDay" class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <InputLabel for="start_time" value="Hora inicio *" />
                    <TextInput id="start_time" v-model="form.start_time" type="time" class="mt-1 block w-full" />
                    <InputError :message="form.errors.start_time" class="mt-2" />
                </div>
                <div>
                    <InputLabel for="end_time" value="Hora fin *" />
                    <TextInput id="end_time" v-model="form.end_time" type="time" class="mt-1 block w-full" />
                    <InputError :message="form.errors.end_time" class="mt-2" />
                </div>
            </div>
            <p v-if="!isFullDay" class="mt-2 text-xs text-gray-500">
                El horario no puede cruzar la medianoche. Para eso cree dos bloqueos.
            </p>
        </div>

        <div>
            <InputLabel for="reason" value="Motivo *" />
            <TextInput
                id="reason"
                v-model="form.reason"
                type="text"
                class="mt-1 block w-full"
                placeholder="Ej: vacaciones, cita médica, capacitación"
            />
            <InputError :message="form.errors.reason" class="mt-2" />
        </div>
    </div>
</template>
