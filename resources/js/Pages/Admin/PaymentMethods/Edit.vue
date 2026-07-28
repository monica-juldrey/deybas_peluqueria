<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({ paymentMethod: Object });
const form = useForm({ name: props.paymentMethod.name });
function submit() { form.patch(route('admin.payment-methods.update', props.paymentMethod.id)); }
</script>

<template>
    <Head title="Editar Medio de Pago" />
    <AdminLayout>
        <template #header><h2 class="text-xl font-semibold leading-tight text-gray-800">Editar Medio de Pago</h2></template>
        <div class="py-12"><div class="mx-auto max-w-7xl sm:px-6 lg:px-8"><div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
            <form @submit.prevent="submit" class="p-6">
                <div class="mb-4"><InputLabel for="name" value="Nombre *" /><TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" autofocus /><InputError :message="form.errors.name" class="mt-2" /></div>
                <div class="flex items-center justify-end mt-6"><Link :href="route('admin.payment-methods.index')" class="me-3 text-sm text-gray-600 underline hover:text-gray-900">Cancelar</Link><PrimaryButton :disabled="form.processing">Actualizar</PrimaryButton></div>
            </form>
        </div></div></div>
    </AdminLayout>
</template>
