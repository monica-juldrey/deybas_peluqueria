<script setup>
import AdminLayout from '@/Layouts/AdminLayout.vue';
import EmployeeColorPicker from '@/Components/EmployeeColorPicker.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const props = defineProps({
    employee: Object,
    palette: Array,
    fallbackColor: String,
});

const form = useForm({
    name: props.employee.name,
    email: props.employee.email,
    password: '',
    password_confirmation: '',
    color: props.employee.color,
});

function submit() {
    form.patch(route('admin.employees.update', props.employee.id), {
        onFinish: () => {
            form.reset('password', 'password_confirmation');
        },
    });
}
</script>

<template>
    <Head title="Editar Empleado" />

    <AdminLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Editar Empleado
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
                            <InputLabel for="email" value="Email" />
                            <TextInput
                                id="email"
                                v-model="form.email"
                                type="email"
                                class="mt-1 block w-full"
                            />
                            <InputError :message="form.errors.email" class="mt-2" />
                        </div>

                        <div class="mb-4">
                            <InputLabel for="password" value="Contraseña (dejar vacío para no cambiar)" />
                            <TextInput
                                id="password"
                                v-model="form.password"
                                type="password"
                                class="mt-1 block w-full"
                            />
                            <InputError :message="form.errors.password" class="mt-2" />
                        </div>

                        <div class="mb-4">
                            <InputLabel for="password_confirmation" value="Confirmar Contraseña" />
                            <TextInput
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                type="password"
                                class="mt-1 block w-full"
                            />
                        </div>

                        <div class="mb-4 border-t border-gray-200 pt-4">
                            <EmployeeColorPicker
                                v-model="form.color"
                                :palette="palette"
                                :fallback="fallbackColor"
                            />
                            <InputError :message="form.errors.color" class="mt-2" />
                        </div>

                        <div class="flex items-center justify-end mt-6">
                            <Link
                                :href="route('admin.employees.index')"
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
