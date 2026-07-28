<script setup>
import { ref, computed, watch, onMounted, onBeforeUnmount } from 'vue';

const props = defineProps({
    modelValue: { type: [String, Number, null], default: '' },
    options: { type: Array, required: true },
    label: { type: String, default: '' },
    placeholder: { type: String, default: 'Seleccionar...' },
    searchPlaceholder: { type: String, default: 'Buscar...' },
    error: { type: String, default: '' },
    trackBy: { type: String, default: 'value' },
    labelBy: { type: String, default: 'label' },
});

const emit = defineEmits(['update:modelValue']);

const open = ref(false);
const search = ref('');
const highlighted = ref(-1);
const container = ref(null);
const searchInput = ref(null);

const selectedOption = computed(() =>
    props.options.find(o => o[props.trackBy] == props.modelValue)
);

const displayValue = computed(() => {
    if (!props.modelValue && props.modelValue !== 0) return '';
    return selectedOption.value ? selectedOption.value[props.labelBy] : '';
});

const filtered = computed(() => {
    if (!search.value) return props.options;
    const q = search.value.toLowerCase();
    return props.options.filter(o =>
        String(o[props.labelBy]).toLowerCase().includes(q)
    );
});

function select(option) {
    emit('update:modelValue', option[props.trackBy]);
    open.value = false;
    search.value = '';
    highlighted.value = -1;
}

function clear(e) {
    e.stopPropagation();
    emit('update:modelValue', '');
    search.value = '';
}

function toggle() {
    open.value = !open.value;
    if (open.value) {
        search.value = '';
        highlighted.value = -1;
        setTimeout(() => searchInput.value?.focus(), 50);
    }
}

function onKeydown(e) {
    if (!open.value) {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            open.value = true;
            setTimeout(() => searchInput.value?.focus(), 50);
        }
        return;
    }

    if (e.key === 'Escape') {
        open.value = false;
        search.value = '';
    } else if (e.key === 'ArrowDown') {
        e.preventDefault();
        highlighted.value = Math.min(highlighted.value + 1, filtered.value.length - 1);
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        highlighted.value = Math.max(highlighted.value - 1, 0);
    } else if (e.key === 'Enter') {
        e.preventDefault();
        if (highlighted.value >= 0 && filtered.value[highlighted.value]) {
            select(filtered.value[highlighted.value]);
        }
    }
}

function onClickOutside(e) {
    if (container.value && !container.value.contains(e.target)) {
        open.value = false;
        search.value = '';
    }
}

onMounted(() => document.addEventListener('click', onClickOutside));
onBeforeUnmount(() => document.removeEventListener('click', onClickOutside));
</script>

<template>
    <div ref="container" class="relative">
        <label v-if="label" class="block text-sm font-medium text-gray-700 mb-1">{{ label }}</label>

        <div
            class="mt-1 block w-full border rounded-md shadow-sm cursor-pointer bg-white text-sm leading-5"
            :class="[
                error ? 'border-red-300 focus:border-red-500 focus:ring-red-500' : 'border-gray-300 focus:border-indigo-500 focus:ring-indigo-500',
                open ? 'ring-1 ring-indigo-500 border-indigo-500' : ''
            ]"
            @click="toggle"
            @keydown="onKeydown"
            tabindex="0"
        >
            <div class="flex items-center justify-between px-3 py-2">
                <span :class="displayValue ? 'text-gray-900' : 'text-gray-400'" class="truncate">
                    {{ displayValue || placeholder }}
                </span>
                <div class="flex items-center gap-1 ms-2 shrink-0">
                    <button
                        v-if="modelValue || modelValue === 0"
                        @click="clear"
                        class="text-gray-400 hover:text-gray-600"
                        type="button"
                    >
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                    <svg class="h-4 w-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                    </svg>
                </div>
            </div>
        </div>

        <div
            v-if="open"
            class="absolute z-50 mt-1 w-full bg-white border border-gray-200 rounded-md shadow-lg max-h-60 overflow-hidden"
        >
            <div class="p-1 border-b border-gray-100">
                <input
                    ref="searchInput"
                    v-model="search"
                    type="text"
                    :placeholder="searchPlaceholder"
                    class="w-full px-3 py-1.5 text-sm border border-gray-200 rounded focus:outline-none focus:border-indigo-400"
                    @keydown="onKeydown"
                />
            </div>
            <ul class="overflow-y-auto max-h-48 py-1">
                <li
                    v-for="(option, i) in filtered"
                    :key="option[trackBy]"
                    @click="select(option)"
                    class="px-3 py-2 text-sm cursor-pointer"
                    :class="[
                        option[trackBy] == modelValue
                            ? 'bg-indigo-50 text-indigo-700 font-medium'
                            : highlighted === i
                                ? 'bg-gray-100 text-gray-900'
                                : 'text-gray-700 hover:bg-gray-50'
                    ]"
                >
                    {{ option[labelBy] }}
                </li>
                <li v-if="filtered.length === 0" class="px-3 py-2 text-sm text-gray-400 text-center">
                    Sin resultados
                </li>
            </ul>
        </div>

        <p v-if="error" class="mt-1 text-sm text-red-600">{{ error }}</p>
    </div>
</template>
