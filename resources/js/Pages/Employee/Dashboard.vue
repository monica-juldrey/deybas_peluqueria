<script setup>
import EmployeeLayout from '@/Layouts/EmployeeLayout.vue';
import MonthlyCalendar from '@/Components/MonthlyCalendar.vue';
import ServiceDetailModal from '@/Components/ServiceDetailModal.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    attentions: Array,
    calendarYear: Number,
    calendarMonth: Number,
});

const selectedService = ref(null);
const showModal = ref(false);

function prevMonth() {
    let m = props.calendarMonth - 1;
    let y = props.calendarYear;
    if (m < 1) { m = 12; y--; }
    router.get(route('employee.dashboard'), { year: y, month: m }, { preserveState: true, replace: true });
}

function nextMonth() {
    let m = props.calendarMonth + 1;
    let y = props.calendarYear;
    if (m > 12) { m = 1; y++; }
    router.get(route('employee.dashboard'), { year: y, month: m }, { preserveState: true, replace: true });
}

function selectService(service) {
    selectedService.value = service;
    showModal.value = true;
}

function closeModal() {
    showModal.value = false;
    selectedService.value = null;
}
</script>

<template>
    <Head title="Dashboard" />

    <EmployeeLayout>
        <template #header>
            <h2 class="text-xl font-semibold leading-tight text-gray-800">
                Dashboard
            </h2>
        </template>

        <div class="py-12">
            <div class="mx-auto max-w-7xl sm:px-6 lg:px-8">
                <div class="mb-4 text-gray-900">
                    Bienvenido, {{ $page.props.auth.user.name }}
                </div>

                <MonthlyCalendar
                    :attentions="attentions"
                    :year="calendarYear"
                    :month="calendarMonth"
                    @prev-month="prevMonth"
                    @next-month="nextMonth"
                    @select-service="selectService"
                />
            </div>
        </div>

        <ServiceDetailModal
            :show="showModal"
            :service="selectedService"
            @close="closeModal"
        />
    </EmployeeLayout>
</template>
