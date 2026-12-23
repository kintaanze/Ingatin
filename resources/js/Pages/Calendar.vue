<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';
import Icon from '../Components/Icon.vue';
import ModalForm from '../Components/ModalForm.vue';
import PageTitle from '../Components/PageTitle.vue';
import { formatDate } from '../data/state';

const props = defineProps({
    month: { type: String, required: true },
    tasks: { type: Array, default: () => [] },
    courses: { type: Array, default: () => [] },
});
const today = new Date();
const todayIso = isoDate(today);
const currentMonth = computed(() => {
    const [year, month] = props.month.split('-').map(Number);
    return new Date(year, month - 1, 1);
});
const selectedDate = ref(initialSelectedDate(props.month));
const agendaModal = ref(false);
const agendaInitial = ref({});
const monthLabel = computed(() => new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(currentMonth.value));
const selectedDateLabel = computed(() => new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
}).format(selectedDate.value));
const calendarDays = computed(() => {
    const first = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth(), 1);
    const mondayOffset = (first.getDay() + 6) % 7;
    const daysInMonth = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
    const cellCount = Math.ceil((mondayOffset + daysInMonth) / 7) * 7;

    return Array.from({ length: cellCount }, (_, index) => {
        const date = new Date(first.getFullYear(), first.getMonth(), index - mondayOffset + 1);
        return { date, day: date.getDate(), iso: isoDate(date), current: date.getMonth() === currentMonth.value.getMonth() };
    });
});
const monthTasks = computed(() => props.tasks);
const upcoming = computed(() => props.tasks.filter((task) => task.due_date >= todayIso && task.status === 'pending'));
const selectedTasks = computed(() => props.tasks.filter((task) => task.due_date === isoDate(selectedDate.value)));
const fields = computed(() => [
    { name: 'title', label: 'Nama agenda' },
    { name: 'course_id', label: 'Mata kuliah', type: 'select', required: false, options: [
        { value: '', label: 'Tanpa mata kuliah' },
        ...props.courses.map((course) => ({ value: course.id, label: course.name })),
    ] },
    { name: 'description', label: 'Deskripsi', type: 'textarea', required: false },
    { name: 'due_date', label: 'Tanggal', type: 'date' },
    { name: 'priority', label: 'Prioritas', type: 'select', options: [
        { value: 'high', label: 'Tinggi' },
        { value: 'medium', label: 'Sedang' },
        { value: 'low', label: 'Rendah' },
    ] },
]);
const taskForm = useForm({ title: '', course_id: '', description: '', due_date: '', due_time: '', priority: 'medium' });

watch(() => props.month, (month) => {
    selectedDate.value = initialSelectedDate(month);
});

function isoDate(date) {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function initialSelectedDate(month) {
    if (isoDate(today).slice(0, 7) === month) {
        return today;
    }

    const [year, monthNumber] = month.split('-').map(Number);
    return new Date(year, monthNumber - 1, 1);
}

function shiftMonth(delta) {
    const nextMonth = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth() + delta, 1);
    router.get('/calendar', { month: isoDate(nextMonth).slice(0, 7) }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

function goToday() {
    router.get('/calendar', { month: isoDate(today).slice(0, 7) }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
    selectedDate.value = today;
}

function addAgenda(values) {
    Object.assign(taskForm, values);
    taskForm.post('/tasks', {
        preserveScroll: true,
        onSuccess: () => {
            agendaModal.value = false;
            taskForm.reset();
        },
    });
}

function openAgendaForm() {
    taskForm.reset();
    taskForm.clearErrors();
    agendaInitial.value = { due_date: isoDate(selectedDate.value) };
    agendaModal.value = true;
}
</script>

<template>
    <Head title="Kalender Akademik" />
    <AppLayout>
        <div class="grid gap-3.5">
            <PageTitle title="Kalender Akademik" subtitle="Lihat jadwal dan tenggat tugas berdasarkan tanggal.">
                <button class="button-primary" @click="openAgendaForm"><Icon name="plus" size="13" />Tambah Agenda</button>
            </PageTitle>

            <div class="grid items-start gap-3.5 md:grid-cols-[minmax(0,1.55fr)_minmax(220px,0.8fr)]">
                <section class="panel p-3.5 sm:p-4">
                    <header class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-[14px] font-semibold capitalize">{{ monthLabel }}</h2>
                        <div class="flex items-center gap-2">
                            <button class="button-secondary min-h-7 px-2" aria-label="Bulan sebelumnya" @click="shiftMonth(-1)"><Icon name="left" size="12" /></button>
                            <button class="button-secondary min-h-7" @click="goToday">Hari ini</button>
                            <button class="button-secondary min-h-7 px-2" aria-label="Bulan berikutnya" @click="shiftMonth(1)"><Icon name="right" size="12" /></button>
                        </div>
                    </header>
                    <div class="mt-3 grid grid-cols-7 border-b border-[#efedf5] pb-2 text-center text-[8px] font-medium text-[#77738d]">
                        <span v-for="day in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']" :key="day">{{ day }}</span>
                    </div>
                    <div class="grid grid-cols-7">
                        <button v-for="cell in calendarDays" :key="cell.iso" :class="['relative flex h-[68px] flex-col items-start p-1.5 text-left text-[9px] transition-colors sm:h-[76px] sm:p-2', cell.current ? 'text-[#302d45]' : 'text-[#aaa6b7]', isoDate(selectedDate) === cell.iso ? 'rounded-lg bg-[#eee8ff]' : '']" @click="selectedDate = cell.date">
                            <span :class="['flex size-5 items-center justify-center rounded-full', isoDate(selectedDate) === cell.iso && cell.current ? 'font-semibold text-[#7253d3]' : '']">{{ cell.day }}</span>
                            <span v-for="task in props.tasks.filter((item) => item.due_date === cell.iso).slice(0, 1)" :key="task.id" :class="['mt-1 max-w-full truncate rounded px-1 py-0.5 text-[7px]', task.status === 'completed' ? 'bg-[#e4f5ef] text-[#38866f] line-through' : task.priority === 'high' ? 'bg-[#ffedf0] text-[#be596e]' : task.priority === 'medium' ? 'bg-[#fff1df] text-[#bd7128]' : 'bg-[#eee8ff] text-[#7253d3]']">{{ task.title }}</span>
                        </button>
                    </div>
                    <footer class="mt-2 flex gap-2 border-t border-[#efedf5] pt-3 text-[8px]"><span class="rounded bg-[#eee8ff] px-2 py-1 text-[#7253d3]">Hari ini</span><span class="rounded bg-[#fff1df] px-2 py-1 text-[#bd7128]">Tenggat tugas</span></footer>
                </section>

                <section class="panel p-3.5 sm:p-4">
                    <h2 class="text-[12px] font-semibold">Agenda</h2>
                    <p class="mt-1 text-[9px] text-[#89859d]">{{ selectedDateLabel }}</p>
                    <div class="mt-2 divide-y divide-[#efedf5]">
                        <button v-for="task in selectedTasks" :key="task.id" class="block w-full py-2.5 text-left" @click="selectedDate = new Date(`${task.due_date}T00:00:00`)">
                            <p class="text-[8px] font-semibold text-[#7958d7]">{{ formatDate(task.due_date) }}</p>
                            <p class="mt-1 text-[9px] font-semibold">{{ task.title }}</p>
                            <div class="mt-0.5 flex items-center justify-between gap-2"><p class="text-[8px] text-[#89859d]">{{ task.course_name || 'Tanpa mata kuliah' }}</p><span :class="['rounded px-1.5 py-0.5 text-[7px]', task.status === 'completed' ? 'bg-[#e4f5ef] text-[#38866f]' : 'bg-[#eee8ff] text-[#7253d3]']">{{ task.status === 'completed' ? 'Selesai' : 'Belum selesai' }}</span></div>
                        </button>
                        <p v-if="selectedTasks.length === 0" class="py-5 text-[9px] text-[#89859d]">Tidak ada tugas pada tanggal ini.</p>
                    </div>
                </section>
            </div>

            <section class="panel p-3.5 sm:p-4">
                <h2 class="text-[12px] font-semibold">{{ monthLabel }} dalam ringkasan</h2>
                <div class="mt-2 grid grid-cols-3 gap-3">
                    <div><p class="text-[18px] font-semibold text-[#7958d7]">{{ monthTasks.length }}</p><p class="text-[9px] text-[#89859d]">Total tugas</p></div>
                    <div><p class="text-[18px] font-semibold text-[#7958d7]">{{ monthTasks.filter((task) => task.status === 'completed').length }}</p><p class="text-[9px] text-[#89859d]">Tugas selesai</p></div>
                    <div><p class="text-[18px] font-semibold text-[#7958d7]">{{ upcoming.length }}</p><p class="text-[9px] text-[#89859d]">Tenggat mendatang</p></div>
                </div>
            </section>
        </div>
        <ModalForm :open="agendaModal" title="Tambah Agenda" :fields="fields" :initial="agendaInitial" :errors="taskForm.errors" :processing="taskForm.processing" @close="agendaModal = false" @submit="addAgenda" />
    </AppLayout>
</template>
