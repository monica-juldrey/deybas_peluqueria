<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    // Home URL of the authenticated user (admin or employee panel), null for guests.
    dashboardUrl: { type: String, default: null },
});

const whatsappNumber = '573113288599';
const whatsappUrl = `https://wa.me/${whatsappNumber}?text=${encodeURIComponent('Hola, quiero agendar una cita')}`;
const mapsUrl = `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent('Calle 51A 4N 68, Evaristo García, Cali, Colombia')}`;

const description =
    "Deyba's Style: peluquería y estética en Cali. Cortes, color, tratamientos capilares, manicure y pedicure, estética facial y depilación. Agenda tu cita por WhatsApp.";

const services = [
    {
        title: 'Peluquería',
        image: '/images/carousel/img1.jpg',
        alt: 'Cabello largo, liso y brillante después de un servicio de peluquería',
        items: [
            'Cortes de cabello para dama',
            'Cortes de cabello para caballero',
            'Cepillado',
            'Planchado de cabello',
            'Peinados',
            'Alisados capilares',
            'Control de frizz',
        ],
    },
    {
        title: 'Colorimetría',
        image: '/images/carousel/img9.jpg',
        alt: 'Cabello liso con mechas y reflejos en tonos miel',
        items: [
            'Aplicación de tintes',
            'Coloración de cabello',
            'Retoque de raíces',
            'Mechas y reflejos',
            'Iluminaciones',
        ],
    },
    {
        title: 'Tratamientos capilares',
        image: '/images/carousel/img7.jpg',
        alt: 'Cabello largo, liso y con mucho brillo después de un tratamiento capilar',
        items: [
            'Hidratación capilar',
            'Rehabilitación capilar',
            'Nutrición capilar',
            'Tratamientos de reparación',
            'Tratamientos de brillo y suavidad',
        ],
    },
    {
        title: 'Manicure y pedicure',
        image: '/images/carousel/img4.jpg',
        alt: 'Manos con uñas decoradas en francés y detalles brillantes',
        items: [
            'Manicure tradicional',
            'Pedicure tradicional',
            'Manicure y pedicure combinados',
            'Uñas semipermanentes',
            'Uñas press-on',
            'Uñas acrílicas',
            'Decoración y diseño de uñas',
        ],
    },
    {
        title: 'Estética facial',
        icon: 'face',
        items: ['Limpieza facial', 'Tratamientos de cuidado facial'],
    },
    {
        title: 'Depilación',
        icon: 'care',
        items: ['Depilación facial', 'Depilación corporal'],
    },
];

const gallery = [
    { src: '/images/carousel/img1.jpg', alt: 'Cabello largo, negro y liso visto de espaldas en el salón' },
    { src: '/images/carousel/img3.jpg', alt: 'Uñas cortas con diseño francés y brillantes' },
    { src: '/images/carousel/img9.jpg', alt: 'Cabello liso con mechas y reflejos' },
    { src: '/images/carousel/img4.jpg', alt: 'Uñas largas con acabado francés y destellos' },
    { src: '/images/carousel/img7.jpg', alt: 'Cabello largo, liso y brillante' },
    { src: '/images/carousel/img6.jpg', alt: 'Uñas decoradas con corazones en degradado rosado y azul' },
    { src: '/images/carousel/img5.jpg', alt: 'Uñas con diseño francés y detalles en lila' },
    { src: '/images/carousel/img2.jpg', alt: 'Afiche del nuevo tratamiento BTX con sus beneficios y duración', highlight: true },
];
</script>

<template>
    <Head title="Deyba's Style — Peluquería y Estética">
        <meta head-key="description" name="description" :content="description" />
        <meta head-key="og:title" property="og:title" content="Deyba's Style — Peluquería y Estética" />
        <meta head-key="og:description" property="og:description" :content="description" />
        <meta head-key="og:image" property="og:image" content="/images/logo.jpg" />
    </Head>

    <div class="min-h-screen bg-white text-gray-900">
        <!-- Top bar -->
        <header class="sticky top-0 z-40 border-b border-[#4DA6B0]/40 bg-black/95 backdrop-blur">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-2 sm:px-6">
                <a
                    href="#inicio"
                    class="flex items-center gap-3 rounded-full focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4DA6B0]"
                    aria-label="Deyba's Style, ir al inicio"
                >
                    <img
                        src="/images/logo.jpg"
                        alt="Logo de Deyba's Style"
                        class="h-11 w-11 rounded-full border-2 border-[#4DA6B0] object-cover"
                    />
                    <span class="hidden text-sm font-semibold tracking-wide text-white sm:inline">Deyba's Style</span>
                </a>

                <Link
                    v-if="dashboardUrl"
                    :href="dashboardUrl"
                    class="inline-flex items-center gap-1.5 rounded-md border border-[#4DA6B0] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#4DA6B0] hover:text-black focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4DA6B0] focus-visible:ring-offset-2 focus-visible:ring-offset-black"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
                        <path d="M10 17l5-5-5-5" />
                        <path d="M15 12H3" />
                    </svg>
                    Mi panel
                </Link>
                <Link
                    v-else
                    :href="route('login')"
                    class="inline-flex items-center gap-1.5 rounded-md border border-[#4DA6B0] px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-[#4DA6B0] hover:text-black focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4DA6B0] focus-visible:ring-offset-2 focus-visible:ring-offset-black"
                >
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4" />
                        <path d="M10 17l5-5-5-5" />
                        <path d="M15 12H3" />
                    </svg>
                    Ingresar
                </Link>
            </div>
        </header>

        <main>
            <!-- Hero -->
            <section id="inicio" class="relative isolate flex min-h-[85vh] items-center overflow-hidden bg-black">
                <img
                    src="/images/carousel/img1.jpg"
                    alt="Cabello largo, negro y liso visto de espaldas en el salón Deyba's Style"
                    class="absolute inset-0 -z-20 h-full w-full object-cover object-top opacity-70"
                />
                <div class="absolute inset-0 -z-10 bg-gradient-to-r from-black/90 via-black/70 to-black/20" aria-hidden="true"></div>

                <div class="mx-auto w-full max-w-6xl px-4 py-16 sm:px-6">
                    <p class="text-sm font-semibold uppercase tracking-[0.25em] text-[#4DA6B0]">Peluquería y estética</p>
                    <h1 class="mt-3 text-4xl font-bold tracking-wide text-white sm:text-6xl">Deyba's Style</h1>
                    <p class="mt-4 max-w-xl text-lg text-gray-100 sm:text-xl">
                        Cuidamos tu cabello, tus uñas y tu imagen para que te sientas increíble.
                    </p>
                    <a
                        :href="whatsappUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="mt-8 inline-flex items-center gap-3 rounded-full bg-[#25D366] px-8 py-4 text-lg font-bold text-black shadow-lg transition hover:bg-[#1ebe5b] focus:outline-none focus-visible:ring-4 focus-visible:ring-white/70"
                    >
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                            <path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.21 3.07.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.69.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35ZM12.05 21.78h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.9-9.88 2.64 0 5.12 1.03 6.99 2.9a9.82 9.82 0 0 1 2.89 6.99c0 5.45-4.44 9.88-9.89 9.88ZM20.52 3.45A11.8 11.8 0 0 0 12.05 0C5.5 0 .16 5.34.16 11.89c0 2.1.55 4.14 1.59 5.95L.06 24l6.3-1.65a11.88 11.88 0 0 0 5.68 1.45h.01c6.55 0 11.89-5.34 11.89-11.89 0-3.18-1.24-6.17-3.48-8.41Z" />
                        </svg>
                        Agenda tu cita
                    </a>
                </div>
            </section>

            <!-- Services -->
            <section id="servicios" class="bg-white py-16" aria-labelledby="servicios-titulo">
                <div class="mx-auto max-w-6xl px-4 sm:px-6">
                    <h2 id="servicios-titulo" class="text-center text-3xl font-bold text-gray-900">Nuestros servicios</h2>
                    <div class="mx-auto mt-2 h-1 w-16 rounded bg-[#4DA6B0]"></div>

                    <div class="mt-10 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                        <article
                            v-for="service in services"
                            :key="service.title"
                            class="flex flex-col overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm transition hover:shadow-lg"
                        >
                            <img
                                v-if="service.image"
                                :src="service.image"
                                :alt="service.alt"
                                loading="lazy"
                                class="h-48 w-full object-cover"
                            />
                            <div
                                v-else
                                class="flex h-48 w-full items-center justify-center bg-gradient-to-br from-[#4DA6B0] to-[#1f5f68]"
                                aria-hidden="true"
                            >
                                <svg
                                    v-if="service.icon === 'face'"
                                    class="h-16 w-16 text-white/90"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                                >
                                    <circle cx="12" cy="12" r="9" />
                                    <path d="M9 10h.01M15 10h.01" />
                                    <path d="M8.5 14.5c1 1.2 2.1 1.8 3.5 1.8s2.5-.6 3.5-1.8" />
                                </svg>
                                <svg
                                    v-else
                                    class="h-16 w-16 text-white/90"
                                    viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"
                                >
                                    <path d="M12 3l1.8 4.6L18.5 9l-4.7 1.4L12 15l-1.8-4.6L5.5 9l4.7-1.4L12 3z" />
                                    <path d="M19 15l.8 2 2 .8-2 .8-.8 2-.8-2-2-.8 2-.8.8-2z" />
                                </svg>
                            </div>

                            <div class="flex-1 p-5">
                                <h3 class="text-xl font-semibold text-gray-900">{{ service.title }}</h3>
                                <ul class="mt-3 space-y-1.5 text-sm text-gray-700">
                                    <li v-for="item in service.items" :key="item" class="flex gap-2">
                                        <span class="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-[#2f7f89]" aria-hidden="true"></span>
                                        <span>{{ item }}</span>
                                    </li>
                                </ul>
                            </div>
                        </article>
                    </div>
                </div>
            </section>

            <!-- Gallery -->
            <section id="galeria" class="bg-black py-16" aria-labelledby="galeria-titulo">
                <div class="mx-auto max-w-6xl px-4 sm:px-6">
                    <h2 id="galeria-titulo" class="text-center text-3xl font-bold text-white">Galería</h2>
                    <div class="mx-auto mt-2 h-1 w-16 rounded bg-[#4DA6B0]"></div>

                    <ul class="mt-10 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                        <li
                            v-for="photo in gallery"
                            :key="photo.src"
                            :class="photo.highlight ? 'col-span-2 row-span-2 relative' : 'relative'"
                        >
                            <img
                                :src="photo.src"
                                :alt="photo.alt"
                                loading="lazy"
                                :class="['w-full rounded-lg border border-[#4DA6B0]/30 object-cover', photo.highlight ? 'h-full min-h-[18rem]' : 'aspect-square']"
                            />
                            <span
                                v-if="photo.highlight"
                                class="absolute left-3 top-3 rounded-full bg-[#4DA6B0] px-3 py-1 text-xs font-bold text-black"
                            >
                                Nuevo tratamiento BTX
                            </span>
                        </li>
                    </ul>
                </div>
            </section>

            <!-- Contact -->
            <!-- TODO: embed a map once the exact location pin is verified; for now only a "Cómo llegar" search link is shown. -->
            <section id="contacto" class="bg-white py-16" aria-labelledby="contacto-titulo">
                <div class="mx-auto max-w-3xl px-4 text-center sm:px-6">
                    <h2 id="contacto-titulo" class="text-3xl font-bold text-gray-900">Contacto</h2>
                    <div class="mx-auto mt-2 h-1 w-16 rounded bg-[#4DA6B0]"></div>

                    <address class="mt-8 space-y-4 not-italic text-gray-800">
                        <p>
                            <span class="block text-sm font-semibold uppercase tracking-wider text-[#2f7f89]">Dirección</span>
                            Calle 51A 4N 68, barrio Evaristo García, Cali
                            <span class="block text-sm text-gray-600">Cerca de Manjar Blanco</span>
                            <a
                                :href="mapsUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="mt-2 inline-flex items-center gap-1.5 rounded text-sm font-semibold text-[#2f7f89] underline hover:text-[#1f5f68] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#4DA6B0]"
                            >
                                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z" />
                                    <circle cx="12" cy="10" r="2.5" />
                                </svg>
                                Cómo llegar
                            </a>
                        </p>
                        <p>
                            <span class="block text-sm font-semibold uppercase tracking-wider text-[#2f7f89]">Horario</span>
                            Horario de atención: lunes a sábado, de 9:00 a. m. a 8:00 p. m.
                            <span class="block text-sm text-gray-600">Domingos y horarios fuera de este rango: solo con cita previa.</span>
                        </p>
                        <p>
                            <span class="block text-sm font-semibold uppercase tracking-wider text-[#2f7f89]">Teléfono</span>
                            <span class="inline-flex items-center gap-2">
                                <span>311-328-85-99</span>
                                <a
                                    :href="whatsappUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    aria-label="Escribir por WhatsApp al 311-328-85-99"
                                    class="rounded-full text-[#128C4A] transition hover:scale-110 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#25D366]"
                                >
                                    <svg class="h-7 w-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                        <path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.21 3.07.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.69.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35ZM12.05 21.78h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.9-9.88 2.64 0 5.12 1.03 6.99 2.9a9.82 9.82 0 0 1 2.89 6.99c0 5.45-4.44 9.88-9.89 9.88ZM20.52 3.45A11.8 11.8 0 0 0 12.05 0C5.5 0 .16 5.34.16 11.89c0 2.1.55 4.14 1.59 5.95L.06 24l6.3-1.65a11.88 11.88 0 0 0 5.68 1.45h.01c6.55 0 11.89-5.34 11.89-11.89 0-3.18-1.24-6.17-3.48-8.41Z" />
                                    </svg>
                                </a>
                            </span>
                        </p>
                    </address>
                </div>
            </section>
        </main>

        <footer class="border-t border-[#4DA6B0]/40 bg-black py-8 text-center text-sm text-gray-300">
            <p class="font-semibold text-[#4DA6B0]">Deyba's Style</p>
            <p class="mt-1">Peluquería y estética · Cali</p>
            <p class="mt-3 text-xs text-gray-400">&copy; {{ new Date().getFullYear() }} Deyba's Style. Todos los derechos reservados.</p>
        </footer>

        <!-- Floating WhatsApp button -->
        <a
            :href="whatsappUrl"
            target="_blank"
            rel="noopener noreferrer"
            aria-label="Escribir por WhatsApp para agendar una cita"
            class="fixed bottom-4 right-4 z-50 flex h-14 w-14 items-center justify-center rounded-full bg-[#25D366] text-black shadow-xl transition hover:scale-110 focus:outline-none focus-visible:ring-4 focus-visible:ring-white/80"
        >
            <svg class="h-8 w-8" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                <path d="M17.47 14.38c-.3-.15-1.76-.87-2.03-.97-.27-.1-.47-.15-.67.15-.2.3-.77.97-.94 1.17-.17.2-.35.22-.65.07-.3-.15-1.26-.46-2.4-1.48-.89-.79-1.49-1.77-1.66-2.07-.17-.3-.02-.46.13-.61.13-.13.3-.35.45-.52.15-.17.2-.3.3-.5.1-.2.05-.37-.02-.52-.08-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.8.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.21 3.07.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.69.63.71.23 1.36.2 1.87.12.57-.09 1.76-.72 2.01-1.41.25-.69.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35ZM12.05 21.78h-.01a9.87 9.87 0 0 1-5.03-1.38l-.36-.21-3.74.98 1-3.65-.24-.37a9.86 9.86 0 0 1-1.51-5.26c0-5.45 4.44-9.88 9.9-9.88 2.64 0 5.12 1.03 6.99 2.9a9.82 9.82 0 0 1 2.89 6.99c0 5.45-4.44 9.88-9.89 9.88ZM20.52 3.45A11.8 11.8 0 0 0 12.05 0C5.5 0 .16 5.34.16 11.89c0 2.1.55 4.14 1.59 5.95L.06 24l6.3-1.65a11.88 11.88 0 0 0 5.68 1.45h.01c6.55 0 11.89-5.34 11.89-11.89 0-3.18-1.24-6.17-3.48-8.41Z" />
            </svg>
        </a>
    </div>
</template>
