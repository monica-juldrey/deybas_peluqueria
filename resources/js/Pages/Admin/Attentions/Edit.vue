<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import SearchableSelect from '@/Components/SearchableSelect.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({
    attention: Object,
    clients: Array,
    services: Array,
    employees: Array,
});

const clientOptions = computed(() => props.clients.map(c => ({ value: c.id, label: c.name })));
const serviceOptions = computed(() => props.services.map(s => ({ value: s.id, label: `${s.name} — $${Number(s.base_price).toLocaleString()}` })));
const employeeOptions = computed(() => props.employees.map(e => ({ value: e.id, label: e.name })));

const form = useForm({
    client_id: props.attention.client_id,
    scheduled_date: props.attention.scheduled_date ? props.attention.scheduled_date.substring(0, 10) : '',
    scheduled_time: props.attention.scheduled_time ? props.attention.scheduled_time.substring(0, 5) : '',
    notes: props.attention.notes || '',
    // `id` identifies an existing line (kept with its additives/discounts);
    // lines without id are created on save and omitted lines are deleted.
    services: (props.attention.services || []).map(s => ({
        id: s.id,
        service_id: s.service_id,
        employee_id: s.employee_id,
        estimated_price: s.estimated_price,
        duration_minutes: s.duration_minutes,
    })),
});

function addService() {
    form.services.push({ id: null, service_id: '', employee_id: '', estimated_price: '', duration_minutes: '' });
}

function removeService(index) {
    if (form.services.length > 1) {
        form.services.splice(index, 1);
    }
}

function onServiceChange(index) {
    const service = props.services.find(s => s.id == form.services[index].service_id);
    if (service) {
        form.services[index].estimated_price = service.base_price;
        form.services[index].duration_minutes = service.duration_minutes || 60;
    }
}

function submit() {
    form.patch(route('admin.attentions.update', props.attention.id));
}
</script>

<template>
    <Head title="Editar Atención" />
    <AdminLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Editar Atención #{{ attention.id }}
            </h2>
        </template>
        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <form @submit.prevent="submit" class="p-6">
                        <div class="mb-6">
                            <SearchableSelect
                                v-model="form.client_id"
                                :options="clientOptions"
                                label="Cliente *"
                                placeholder="Seleccionar cliente..."
                                searchPlaceholder="Buscar cliente..."
                                :error="form.errors.client_id"
                            />
                        </div>

                        <div class="mb-6 flex flex-wrap gap-4">
                            <div class="flex-1 min-w-[200px]">
                                <InputLabel for="scheduled_date" value="Fecha Programada *" />
                                <TextInput id="scheduled_date" v-model="form.scheduled_date" type="date" class="mt-1 block w-full" />
                                <InputError :message="form.errors.scheduled_date" class="mt-2" />
                            </div>
                            <div class="flex-1 min-w-[200px]">
                                <InputLabel for="scheduled_time" value="Hora Programada" />
                                <TextInput id="scheduled_time" v-model="form.scheduled_time" type="time" class="mt-1 block w-full" />
                                <InputError :message="form.errors.scheduled_time" class="mt-2" />
                            </div>
                        </div>

                        <div class="mb-6">
                            <InputLabel value="Servicios" />
                            <InputError :message="form.errors.services" class="mt-2" />
                            <div v-for="(service, index) in form.services" :key="service.id ?? 'new-' + index" class="mt-3 flex flex-wrap items-end gap-3 rounded-lg border p-4">
                                <div class="flex-1 min-w-[200px]">
                                    <SearchableSelect
                                        v-model="service.service_id"
                                        :options="serviceOptions"
                                        :label="'Servicio ' + (index + 1)"
                                        placeholder="Seleccionar..."
                                        searchPlaceholder="Buscar servicio..."
                                        :error="form.errors['services.' + index + '.service_id']"
                                        @update:modelValue="onServiceChange(index)"
                                    />
                                </div>
                                <div class="flex-1 min-w-[200px]">
                                    <SearchableSelect
                                        v-model="service.employee_id"
                                        :options="employeeOptions"
                                        label="Empleado *"
                                        placeholder="Seleccionar..."
                                        searchPlaceholder="Buscar empleado..."
                                        :error="form.errors['services.' + index + '.employee_id']"
                                    />
                                </div>
                                <div class="w-40">
                                    <InputLabel value="Precio Estimado *" />
                                    <TextInput v-model="service.estimated_price" type="number" step="0.01" min="0" class="mt-1 block w-full" />
                                    <InputError :message="form.errors['services.' + index + '.estimated_price']" class="mt-2" />
                                </div>
                                <div class="w-32">
                                    <InputLabel value="Duración (min)" />
                                    <TextInput v-model="service.duration_minutes" type="number" step="5" min="5" class="mt-1 block w-full" />
                                    <InputError :message="form.errors['services.' + index + '.duration_minutes']" class="mt-2" />
                                </div>
                                <button v-if="form.services.length > 1" type="button" @click="removeService(index)" class="mb-1 text-red-600 hover:text-red-900 text-sm">Quitar</button>
                            </div>
                            <button type="button" @click="addService" class="mt-3 text-sm text-indigo-600 hover:text-indigo-900">+ Agregar otro servicio</button>
                        </div>

                        <div class="mb-6">
                            <InputLabel for="notes" value="Notas" />
                            <textarea
                                id="notes"
                                v-model="form.notes"
                                class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                                rows="3"
                            />
                            <InputError :message="form.errors.notes" class="mt-2" />
                        </div>

                        <div class="flex items-center justify-end">
                            <Link
                                :href="route('admin.attentions.show', attention.id)"
                                class="me-3 text-sm text-gray-600 underline hover:text-gray-900"
                            >
                                Cancelar
                            </Link>
                            <PrimaryButton :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                                Actualizar
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
