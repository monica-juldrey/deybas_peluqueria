<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    service: Object,
});

const form = useForm({
    name: props.service.name,
    description: props.service.description || '',
    base_price: props.service.base_price,
    duration_minutes: props.service.duration_minutes || 60,
    is_active: props.service.is_active,
});

function submit() {
    form.patch(route('admin.services.update', props.service.id));
}
</script>

<template>
    <Head title="Editar Servicio" />

    <AdminLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Editar Servicio
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
                    <form @submit.prevent="submit" class="p-6">
                        <div class="mb-4">
                            <InputLabel for="name" value="Nombre" />
                            <TextInput
                                id="name"
                                v-model="form.name"
                                type="text"
                                class="mt-1 block w-full"
                                autofocus
                            />
                            <InputError :message="form.errors.name" class="mt-2" />
                        </div>

                        <div class="mb-4">
                            <InputLabel for="description" value="Descripción" />
                            <textarea
                                id="description"
                                v-model="form.description"
                                class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                                rows="3"
                            />
                            <InputError :message="form.errors.description" class="mt-2" />
                        </div>

                        <div class="mb-4">
                            <InputLabel for="base_price" value="Precio Base" />
                            <TextInput
                                id="base_price"
                                v-model="form.base_price"
                                type="number"
                                step="0.01"
                                min="0"
                                class="mt-1 block w-full"
                            />
                            <InputError :message="form.errors.base_price" class="mt-2" />
                        </div>

                        <div class="mb-4">
                            <InputLabel for="duration_minutes" value="Duración (minutos)" />
                            <TextInput
                                id="duration_minutes"
                                v-model="form.duration_minutes"
                                type="number"
                                step="5"
                                min="5"
                                class="mt-1 block w-full"
                            />
                            <InputError :message="form.errors.duration_minutes" class="mt-2" />
                        </div>

                        <div class="mb-4">
                            <InputLabel for="is_active" value="Activo" />
                            <select
                                id="is_active"
                                v-model="form.is_active"
                                class="mt-1 block w-full border-gray-300 rounded-md shadow-sm"
                            >
                                <option :value="true">Si</option>
                                <option :value="false">No</option>
                            </select>
                        </div>

                        <div class="flex items-center justify-end mt-6">
                            <Link
                                :href="route('admin.services.index')"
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
