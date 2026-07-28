<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({ discount: Object });
const form = useForm({ name: props.discount.name, type: props.discount.type, value: props.discount.value });
function submit() { form.patch(route('admin.discounts.update', props.discount.id)); }
</script>

<template>
    <Head title="Editar Descuento" />
    <AdminLayout>
        <template #header><h2 class="text-xl font-semibold leading-tight text-gray-800">Editar Descuento</h2></template>
        <div class="py-12"><div class="mx-auto max-w-7xl sm:px-6 lg:px-8"><div class="overflow-hidden bg-white shadow-sm sm:rounded-lg">
            <form @submit.prevent="submit" class="p-6">
                <div class="mb-4"><InputLabel for="name" value="Nombre *" /><TextInput id="name" v-model="form.name" type="text" class="mt-1 block w-full" autofocus /><InputError :message="form.errors.name" class="mt-2" /></div>
                <div class="mb-4"><InputLabel for="type" value="Tipo *" /><select id="type" v-model="form.type" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm"><option value="percentage">Porcentaje</option><option value="fixed">Fijo</option></select></div>
                <div class="mb-4"><InputLabel for="value" value="Valor *" /><TextInput id="value" v-model="form.value" type="number" step="0.01" min="0" class="mt-1 block w-full" /><InputError :message="form.errors.value" class="mt-2" /></div>
                <div class="flex items-center justify-end mt-6"><Link :href="route('admin.discounts.index')" class="me-3 text-sm text-gray-600 underline hover:text-gray-900">Cancelar</Link><PrimaryButton :disabled="form.processing">Actualizar</PrimaryButton></div>
            </form>
        </div></div></div>
    </AdminLayout>
</template>
