<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = defineProps({
    slides: { type: Array, required: true }, // [{ src, alt }]
    interval: { type: Number, default: 5000 },
});

const current = ref(0);
const paused = ref(false);
let timer = null;

const goTo = (index) => {
    current.value = (index + props.slides.length) % props.slides.length;
};

const stop = () => {
    if (timer) clearInterval(timer);
    timer = null;
};

const start = () => {
    stop();
    timer = setInterval(() => {
        if (!paused.value) goTo(current.value + 1);
    }, props.interval);
};

onMounted(start);
onBeforeUnmount(stop);
</script>

<template>
    <div
        class="relative h-full w-full overflow-hidden bg-black"
        role="region"
        aria-roledescription="carrusel"
        aria-label="Galería de trabajos del salón"
        @mouseenter="paused = true"
        @mouseleave="paused = false"
    >
        <img
            v-for="(slide, i) in slides"
            :key="slide.src"
            :src="slide.src"
            :alt="slide.alt"
            :loading="i === 0 ? 'eager' : 'lazy'"
            class="absolute inset-0 h-full w-full object-cover transition-opacity duration-1000 ease-in-out"
            :class="i === current ? 'opacity-100' : 'opacity-0'"
            :aria-hidden="i !== current"
        />

        <div
            class="pointer-events-none absolute inset-0 bg-gradient-to-t from-black/60 via-transparent to-transparent"
        ></div>

        <div class="absolute bottom-4 left-0 right-0 flex justify-center gap-2">
            <button
                v-for="(slide, i) in slides"
                :key="'dot-' + slide.src"
                type="button"
                class="h-2.5 rounded-full transition-all duration-300 focus:outline-none focus:ring-2 focus:ring-white"
                :class="
                    i === current
                        ? 'w-6 bg-[#4DA6B0]'
                        : 'w-2.5 bg-white/60 hover:bg-white'
                "
                :aria-label="`Ir a la imagen ${i + 1}`"
                :aria-current="i === current"
                @click="goTo(i)"
            ></button>
        </div>
    </div>
</template>
