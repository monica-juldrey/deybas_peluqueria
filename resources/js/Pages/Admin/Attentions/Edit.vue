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
});

const clientOptions = computed(() => props.clients.map(c => ({ value: c.id, label: c.name })));

const form = useForm({
    client_id: props.attention.client_id,
    scheduled_date: props.attention.scheduled_date ? props.attention.scheduled_date.substring(0, 10) : '',
    scheduled_time: props.attention.scheduled_time || '',
    notes: props.attention.notes || '',
});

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
                        <div class="mb-4">
                            <SearchableSelect
                                v-model="form.client_id"
                                :options="clientOptions"
                                label="Cliente *"
                                placeholder="Seleccionar cliente..."
                                searchPlaceholder="Buscar cliente..."
                                :error="form.errors.client_id"
                            />
                        </div>

                        <div class="mb-4 flex flex-wrap gap-4">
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

                        <div class="mb-4">
                            <InputLabel for="notes" value="Notas" />
                            <textarea
                                id="notes"
                                v-model="form.notes"
                                class="mt-1 block w-full border-gray-300 rounded-md shadow-sm"
                                rows="3"
                            />
                            <InputError :message="form.errors.notes" class="mt-2" />
                        </div>

                        <div class="flex items-center justify-end mt-6">
                            <Link
                                :href="route('admin.attentions.show', attention.id)"
                                class="me-3 text-sm text-gray-600 underline hover:text-gray-900"
                            >
                                Cancelar
                            </Link>
                            <PrimaryButton :disabled="form.processing">
                                Actualizar
                            </PrimaryButton>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
