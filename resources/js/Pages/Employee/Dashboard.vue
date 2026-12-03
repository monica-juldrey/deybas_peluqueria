<script setup>
import EmployeeLayout from '@/Layouts/EmployeeLayout.vue';
import AttentionGridPanel from '@/Components/AttentionGridPanel.vue';
import AttentionList from '@/Components/AttentionList.vue';
import MonthlyCalendar from '@/Components/MonthlyCalendar.vue';
import ServiceDetailModal from '@/Components/ServiceDetailModal.vue';
import ViewTabs from '@/Components/ViewTabs.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    attentions: Array,
    // Only the authenticated employee (own column in the day grid).
    employees: { type: Array, default: () => [] },
    blocks: { type: Array, default: () => [] },
    calendarYear: Number,
    calendarMonth: Number,
});

const activeTab = ref('calendar');
const selectedService = ref(null);
const showModal = ref(false);

function goToMonth(y, m) {
    router.get(route('employee.dashboard'), { year: y, month: m }, { preserveState: true, replace: true });
}

function prevMonth() {
    props.calendarMonth === 1
        ? goToMonth(props.calendarYear - 1, 12)
        : goToMonth(props.calendarYear, props.calendarMonth - 1);
}

function nextMonth() {
    props.calendarMonth === 12
        ? goToMonth(props.calendarYear + 1, 1)
        : goToMonth(props.calendarYear, props.calendarMonth + 1);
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

                <ViewTabs v-model="activeTab" />

                <MonthlyCalendar
                    v-if="activeTab === 'calendar'"
                    :attentions="attentions"
                    :year="calendarYear"
                    :month="calendarMonth"
                    readonly
                    @prev-month="prevMonth"
                    @next-month="nextMonth"
                    @select-service="selectService"
                />

                <AttentionGridPanel
                    v-if="activeTab === 'grid'"
                    :attentions="attentions"
                    :employees="employees"
                    :blocks="blocks"
                    readonly
                    @select-service="selectService"
                />

                <AttentionList
                    v-if="activeTab === 'list'"
                    :attentions="attentions"
                    show-route="employee.attentions.show"
                    empty-message="No tienes atenciones asignadas en este mes."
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
