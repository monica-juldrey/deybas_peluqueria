<script setup>
import Checkbox from '@/Components/Checkbox.vue';
import ImageCarousel from '@/Components/ImageCarousel.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};

const slides = [
    { src: '/images/carousel/img1.jpg', alt: 'Cabello con color y peinado terminado en el salón' },
    { src: '/images/carousel/img3.jpg', alt: "Corte y estilo de cabello realizado en Deyba's Style" },
    { src: '/images/carousel/img4.jpg', alt: 'Cabello con brillo y cuidado profesional' },
    { src: '/images/carousel/img5.jpg', alt: 'Manicure con diseño elegante' },
    { src: '/images/carousel/img6.jpg', alt: 'Uñas decoradas con acabado impecable' },
    { src: '/images/carousel/img7.jpg', alt: 'Peinado y color para toda ocasión' },
    { src: '/images/carousel/img9.jpg', alt: 'Resultado de un tratamiento capilar en el salón' },
];
</script>

<template>
    <Head title="Iniciar sesión" />

    <div class="flex min-h-screen flex-col bg-black lg:flex-row">
        <!-- Carousel -->
        <div class="h-64 w-full sm:h-80 lg:h-auto lg:min-h-screen lg:w-1/2">
            <ImageCarousel :slides="slides" :interval="5000" />
        </div>

        <!-- Login card + contact -->
        <div class="flex w-full flex-1 flex-col items-center justify-center px-6 py-10 lg:w-1/2">
            <div class="w-full max-w-md">
                <div class="flex flex-col items-center">
                    <img
                        src="/images/logo.jpg"
                        alt="Logo de Deyba's Style"
                        class="h-28 w-28 rounded-full border-2 border-[#4DA6B0] object-cover"
                    />
                    <h1 class="mt-4 text-2xl font-semibold tracking-wide text-white">
                        Iniciar sesión
                    </h1>
                </div>

                <div class="mt-6 rounded-xl border border-[#4DA6B0]/40 bg-white px-6 py-6 shadow-xl">
                    <div v-if="status" class="mb-4 text-sm font-medium text-[#2f7f89]">
                        {{ status }}
                    </div>

                    <form @submit.prevent="submit">
                        <div>
                            <InputLabel for="email" value="Correo electrónico" />

                            <TextInput
                                id="email"
                                type="email"
                                class="mt-1 block w-full border-gray-300 focus:border-[#4DA6B0] focus:ring-[#4DA6B0]"
                                v-model="form.email"
                                required
                                autofocus
                                autocomplete="username"
                            />

                            <InputError class="mt-2" :message="form.errors.email" />
                        </div>

                        <div class="mt-4">
                            <InputLabel for="password" value="Contraseña" />

                            <TextInput
                                id="password"
                                type="password"
                                class="mt-1 block w-full border-gray-300 focus:border-[#4DA6B0] focus:ring-[#4DA6B0]"
                                v-model="form.password"
                                required
                                autocomplete="current-password"
                            />

                            <InputError class="mt-2" :message="form.errors.password" />
                        </div>

                        <div class="mt-4 block">
                            <label class="flex items-center">
                                <Checkbox
                                    name="remember"
                                    v-model:checked="form.remember"
                                    class="text-[#4DA6B0] focus:ring-[#4DA6B0]"
                                />
                                <span class="ms-2 text-sm text-gray-600">Recordarme</span>
                            </label>
                        </div>

                        <div class="mt-6 flex flex-col gap-4">
                            <button
                                type="submit"
                                class="w-full rounded-md bg-[#4DA6B0] px-4 py-2.5 text-sm font-semibold uppercase tracking-widest text-black transition hover:bg-[#5BA8B3] focus:outline-none focus:ring-2 focus:ring-[#4DA6B0] focus:ring-offset-2 disabled:opacity-25"
                                :disabled="form.processing"
                            >
                                Ingresar
                            </button>

                            <Link
                                v-if="canResetPassword"
                                :href="route('password.request')"
                                class="rounded-md text-center text-sm text-gray-600 underline hover:text-[#2f7f89] focus:outline-none focus:ring-2 focus:ring-[#4DA6B0] focus:ring-offset-2"
                            >
                                ¿Olvidaste tu contraseña?
                            </Link>
                        </div>
                    </form>
                </div>

                <!-- Contact info -->
                <div class="mt-8 text-center text-sm text-gray-300">
                    <p class="font-semibold text-[#4DA6B0]">Deyba's Style</p>
                    <p class="mt-2 flex items-center justify-center gap-2">
                        <span>Tel. 311-328-85-99</span>
                        <a
                            href="https://wa.me/573113288599"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Escribir por WhatsApp al 311-328-85-99"
                            class="rounded-full text-[#25D366] transition hover:scale-110 focus:outline-none focus:ring-2 focus:ring-[#25D366]"
                        >
                            <svg
                                xmlns="http://www.w3.org/2000/svg"
                                viewBox="0 0 24 24"
                                class="h-6 w-6"
                                fill="currentColor"
                                aria-hidden="true"
                            >
                                <path
                                    d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.21 3.07.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.69.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35ZM12.05 21.78h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.9-9.88 2.64 0 5.12 1.03 6.99 2.9a9.82 9.82 0 0 1 2.89 6.99c0 5.45-4.44 9.88-9.89 9.88ZM20.52 3.45A11.8 11.8 0 0 0 12.05 0C5.5 0 .16 5.34.16 11.89c0 2.1.55 4.14 1.59 5.95L.06 24l6.3-1.65a11.88 11.88 0 0 0 5.68 1.45h.01c6.55 0 11.89-5.34 11.89-11.89 0-3.18-1.24-6.17-3.48-8.41Z"
                                />
                            </svg>
                        </a>
                    </p>
                    <p class="mt-1">Calle 51A 4N 68, barrio Evaristo García, Cali</p>
                    <p class="text-xs text-gray-400">Cerca de Manjar Blanco</p>
                </div>
            </div>
        </div>
    </div>
</template>
