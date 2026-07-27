<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    product: Object,
});

const form = useForm({
    name: props.product.name,
    description: props.product.description || '',
    image: null,
    quantity: props.product.quantity,
    cost_value: props.product.cost_value,
    public_price: props.product.public_price,
});

const imagePreview = ref(props.product.image ? '/storage/' + props.product.image : null);

function handleImage(event) {
    const file = event.target.files[0];
    if (file) {
        form.image = file;
        imagePreview.value = URL.createObjectURL(file);
    }
}

function submit() {
    form.patch(route('admin.products.update', props.product.id));
}
</script>

<template>
    <Head title="Editar Producto" />

    <AdminLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Editar Producto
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
                            <InputLabel for="image" value="Imagen" />
                            <input
                                id="image"
                                type="file"
                                accept="image/*"
                                @change="handleImage"
                                class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                            />
                            <InputError :message="form.errors.image" class="mt-2" />
                            <img
                                v-if="imagePreview"
                                :src="imagePreview"
                                class="mt-2 h-20 w-20 rounded object-cover"
                            />
                        </div>

                        <div class="mb-4">
                            <InputLabel for="quantity" value="Cantidad" />
                            <TextInput
                                id="quantity"
                                v-model="form.quantity"
                                type="number"
                                min="0"
                                class="mt-1 block w-full"
                            />
                            <InputError :message="form.errors.quantity" class="mt-2" />
                        </div>

                        <div class="mb-4">
                            <InputLabel for="cost_value" value="Valor de Compra" />
                            <TextInput
                                id="cost_value"
                                v-model="form.cost_value"
                                type="number"
                                step="0.01"
                                min="0"
                                class="mt-1 block w-full"
                            />
                            <InputError :message="form.errors.cost_value" class="mt-2" />
                        </div>

                        <div class="mb-4">
                            <InputLabel for="public_price" value="Precio al Público" />
                            <TextInput
                                id="public_price"
                                v-model="form.public_price"
                                type="number"
                                step="0.01"
                                min="0"
                                class="mt-1 block w-full"
                            />
                            <InputError :message="form.errors.public_price" class="mt-2" />
                        </div>

                        <div class="flex items-center justify-end mt-6">
                            <Link
                                :href="route('admin.products.index')"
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
