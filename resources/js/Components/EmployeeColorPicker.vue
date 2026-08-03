<script setup>
import InputLabel from '@/Components/InputLabel.vue';
import { computed } from 'vue';

const props = defineProps({
    // null means "no explicit choice" — the server assigns a palette colour.
    modelValue: { type: String, default: null },
    palette: { type: Array, required: true },
    // Colour the server would fall back to, so "Automático" shows a real preview
    // instead of an empty box.
    fallback: { type: String, default: '#2563EB' },
});

const emit = defineEmits(['update:modelValue']);

const isAutomatic = computed(() => !props.modelValue);

const previewColor = computed(() => props.modelValue || props.fallback);

function select(color) {
    emit('update:modelValue', color);
}

function useAutomatic() {
    emit('update:modelValue', null);
}

function normalize(event) {
    // The native input always yields lowercase #rrggbb; uppercase it so stored
    // values look consistent next to the palette constants.
    emit('update:modelValue', event.target.value.toUpperCase());
}
</script>

<template>
    <div>
        <InputLabel value="Color en el calendario" />
        <p class="mt-1 text-xs text-gray-500">
            Distingue a este empleado en el calendario y en la grilla diaria.
        </p>

        <div class="mt-3 flex items-center gap-3">
            <span
                class="inline-block h-9 w-9 shrink-0 rounded-full border-2 border-white ring-1 ring-gray-300"
                :style="{ backgroundColor: previewColor }"
                :title="previewColor"
            />
            <span class="text-sm text-gray-600">
                {{ isAutomatic ? `Automático (${fallback})` : previewColor }}
            </span>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-2">
            <button
                v-for="color in palette"
                :key="color"
                type="button"
                @click="select(color)"
                class="h-8 w-8 rounded-full ring-offset-2 transition hover:scale-110"
                :class="modelValue === color ? 'ring-2 ring-gray-900' : 'ring-1 ring-gray-300'"
                :style="{ backgroundColor: color }"
                :title="color"
            />
        </div>

        <div class="mt-3 flex items-center gap-4">
            <label class="inline-flex items-center gap-2 text-sm text-gray-600">
                <span>Personalizado</span>
                <input
                    type="color"
                    :value="previewColor"
                    @input="normalize"
                    class="h-8 w-14 cursor-pointer rounded border border-gray-300 bg-white p-0.5"
                />
            </label>

            <button
                v-if="!isAutomatic"
                type="button"
                @click="useAutomatic"
                class="text-sm text-gray-600 underline hover:text-gray-900"
            >
                Usar automático
            </button>
        </div>
    </div>
</template>
