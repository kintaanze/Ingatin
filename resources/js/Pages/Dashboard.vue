<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';
import Icon from '../Components/Icon.vue';
import PageTitle from '../Components/PageTitle.vue';
import StatCard from '../Components/StatCard.vue';
import RobotIllustration from '../Components/RobotIllustration.vue';
import ModalForm from '../Components/ModalForm.vue';

const props = defineProps({
    month: { type: String, required: true },
    summary: { type: Object, default: () => ({ total: 0, pending: 0, completed: 0, upcoming: 0 }) },
    upcomingTasks: { type: Array, default: () => [] },
    todayTasks: { type: Array, default: () => [] },
    calendarTasks: { type: Array, default: () => [] },
    courses: { type: Array, default: () => [] },
    deviceSummary: { type: Object, default: () => ({ registered: 0, communicating: 0 }) },
});
const taskModal = ref(false);
const today = new Date();
const todayIso = toIsoDate(today);
const upcoming = computed(() => props.upcomingTasks);
const todayAgenda = computed(() => props.todayTasks);
const doneCount = computed(() => props.summary.completed);
const completion = computed(() => props.summary.total ? Math.round(doneCount.value / props.summary.total * 100) : 0);
const dateLabel = new Intl.DateTimeFormat('id-ID', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
}).format(today);
const calendarMonth = computed(() => {
    const [year, month] = props.month.split('-').map(Number);
    return new Date(year, month - 1, 1);
});
const calendarLabel = computed(() => new Intl.DateTimeFormat('id-ID', {
    month: 'long',
    year: 'numeric',
}).format(calendarMonth.value));
const modalFields = computed(() => [
    { name: 'title', label: 'Nama tugas' },
    { name: 'course_id', label: 'Mata kuliah', type: 'select', required: false, options: [
        { value: '', label: 'Tanpa mata kuliah' },
        ...props.courses.map((course) => ({ value: course.id, label: course.name })),
    ] },
    { name: 'description', label: 'Deskripsi', type: 'textarea', required: false },
    { name: 'due_date', label: 'Tenggat', type: 'date' },
    { name: 'priority', label: 'Prioritas', type: 'select', options: [
        { value: 'high', label: 'Tinggi' },
        { value: 'medium', label: 'Sedang' },
        { value: 'low', label: 'Rendah' },
    ] },
]);
const taskForm = useForm({ title: '', course_id: '', description: '', due_date: '', due_time: '', priority: 'medium' });

function addTask(values) {
    Object.assign(taskForm, values);
    taskForm.post('/tasks', {
        preserveScroll: true,
        onSuccess: () => {
            taskModal.value = false;
            taskForm.reset();
        },
    });
}

function toIsoDate(date) {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

function shiftCalendarMonth(delta) {
    const nextMonth = new Date(calendarMonth.value.getFullYear(), calendarMonth.value.getMonth() + delta, 1);

    router.get('/dashboard', { month: toIsoDate(nextMonth).slice(0, 7) }, {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

const calendarDays = computed(() => {
    const first = new Date(calendarMonth.value.getFullYear(), calendarMonth.value.getMonth(), 1);
    const offset = (first.getDay() + 6) % 7;
    const count = Math.ceil((offset + new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate()) / 7) * 7;

    return Array.from({ length: count }, (_, index) => {
        const date = new Date(first.getFullYear(), first.getMonth(), index - offset + 1);

        return { day: date.getDate(), iso: toIsoDate(date), current: date.getMonth() === first.getMonth() };
    });
});
</script>

<template>
    <Head title="Dashboard" />
    <AppLayout>
        <div class="grid gap-4">
            <section class="relative flex min-h-[160px] items-center justify-between overflow-hidden rounded-xl bg-[#eee8ff] px-5 py-5 sm:px-6">
                <div class="relative z-10 max-w-[65%]">
                    <p class="flex items-center gap-1.5 text-[9px] font-semibold text-[#7253d3]"><Icon name="calendar" size="11" /> {{ dateLabel }}</p>
                    <h1 class="mt-2 text-[24px] font-semibold tracking-[-0.04em] text-[#302d45]">Selamat datang!</h1>
                    <p class="mt-1 text-[10px] text-[#89859d]">Kelola tugas kuliah dan pantau tenggatmu dalam satu tempat.</p>
                    <button class="button-primary mt-2" @click="taskModal = true"><Icon name="plus" size="13" />Tambah Tugas</button>
                </div>
                <RobotIllustration class="absolute -bottom-1 right-4 hidden sm:block md:right-8" />
                <div class="absolute bottom-[-18px] right-5 sm:hidden"><RobotIllustration /></div>
            </section>

            <section class="grid grid-cols-2 gap-2.5 md:grid-cols-4">
                <StatCard label="Total Tugas" :value="props.summary.total" icon="list" tone="purple" />
                <StatCard label="Belum Selesai" :value="props.summary.pending" icon="clock" tone="blue" />
                <StatCard label="Mendekati Deadline" :value="props.summary.upcoming" icon="alert" tone="orange" />
                <StatCard label="Tugas Selesai" :value="doneCount" icon="check" tone="green" />
            </section>

            <div class="grid gap-3.5 md:grid-cols-[minmax(0,1.45fr)_minmax(245px,0.85fr)]">
                <div class="grid content-start gap-3.5">
                    <section class="panel p-3.5 sm:p-4">
                        <header class="mb-2.5 flex items-center justify-between">
                            <div><h2 class="text-[12px] font-semibold">Tugas Mendesak</h2><p class="text-[9px] text-[#89859d]">Prioritaskan tugas dengan tenggat terdekat.</p></div>
                            <Link href="/tasks" class="flex items-center gap-1 text-[9px] font-semibold text-[#795bd8]">Lihat semua <Icon name="right" size="11" /></Link>
                        </header>
                        <div v-for="(task, index) in upcoming" :key="task.id" class="flex items-center gap-2.5 border-t border-[#efedf5] py-2.5 first:border-0">
                            <span :class="['flex size-8 shrink-0 items-center justify-center rounded-lg', index === 0 ? 'bg-[#ffedf0] text-[#db6279]' : index === 1 ? 'bg-[#fff1df] text-[#bd7128]' : 'bg-[#edf2ff] text-[#5d7ccb]']"><Icon name="tasks" size="14" /></span>
                            <div class="min-w-0 flex-1"><p class="truncate text-[10px] font-semibold">{{ task.title }}</p><p class="truncate text-[9px] text-[#89859d]">{{ task.course_name || 'Tanpa mata kuliah' }}</p></div>
                            <span class="hidden text-[8px] text-[#89859d] sm:inline">{{ new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short' }).format(new Date(`${task.due_date}T00:00:00`)) }}</span>
                            <span :class="['rounded-md px-2 py-1 text-[8px] font-medium', task.priority === 'high' ? 'bg-[#ffedf0] text-[#be596e]' : task.priority === 'medium' ? 'bg-[#fff1df] text-[#bd7128]' : 'bg-[#edf2ff] text-[#5d7ccb]']">{{ task.priority === 'high' ? 'Tinggi' : task.priority === 'medium' ? 'Sedang' : 'Rendah' }}</span>
                            <Link href="/tasks" class="text-[#89859d]" aria-label="Lihat detail tugas"><Icon name="right" size="12" /></Link>
                        </div>
                        <p v-if="upcoming.length === 0" class="border-t border-[#efedf5] py-6 text-center text-[9px] text-[#89859d]">Belum ada tugas mendekati tenggat.</p>
                    </section>
                    <section class="panel p-3.5 sm:p-4">
                        <div class="flex items-center justify-between"><div><h2 class="text-[11px] font-semibold">Progres Penyelesaian</h2><p class="text-[9px] text-[#89859d]">{{ props.summary.total ? `${doneCount} dari ${props.summary.total} tugas selesai` : 'Tambahkan tugas untuk melihat progres.' }}</p></div><strong class="text-[13px] text-[#805ee4]">{{ completion }}%</strong></div>
                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-[#eee8ff]"><div class="h-full rounded-full bg-[#7958d7]" :style="{ width: `${completion}%` }"></div></div>
                    </section>
                </div>

                <div class="grid content-start gap-3.5">
                    <section class="panel p-3.5 sm:p-4">
                        <header class="flex items-start justify-between"><div><h2 class="text-[12px] font-semibold">Kalender Tugas</h2><p class="text-[9px] capitalize text-[#89859d]">{{ calendarLabel }}</p></div><div class="flex gap-1"><button class="px-1 text-[#89859d]" aria-label="Bulan sebelumnya" @click="shiftCalendarMonth(-1)">‹</button><button class="px-1 text-[#89859d]" aria-label="Bulan berikutnya" @click="shiftCalendarMonth(1)">›</button></div></header>
                        <div class="mt-3 grid grid-cols-7 gap-y-1 text-center">
                            <span v-for="day in ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min']" :key="day" class="pb-1 text-[8px] text-[#89859d]">{{ day }}</span>
                            <span v-for="date in calendarDays" :key="date.iso" :class="['relative flex h-7 items-center justify-center text-[9px]', date.current ? 'text-[#514d66]' : 'text-[#aaa6b7]']">
                                <span :class="date.iso === todayIso ? 'flex size-6 items-center justify-center rounded-md bg-[#7958d7] text-white' : ''">{{ date.day }}</span>
                                <i v-if="props.calendarTasks.some((task) => task.due_date === date.iso)" class="absolute bottom-0.5 size-1 rounded-full bg-[#7958d7]"></i>
                            </span>
                        </div>
                        <div class="mt-2 border-t border-[#efedf5] pt-2"><p class="text-[9px] font-semibold">Agenda · {{ new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short' }).format(today) }}</p><p class="text-[9px] text-[#89859d]">{{ todayAgenda.length ? `${todayAgenda.length} agenda pada hari ini.` : 'Tidak ada agenda pada hari ini.' }}</p></div>
                    </section>
                    <section class="panel flex items-center gap-3 p-3.5 sm:p-4">
                        <span class="flex size-9 items-center justify-center rounded-lg bg-[#eee8ff] text-[#7958d7]"><Icon name="bot" size="17" /></span>
                        <div class="min-w-0 flex-1"><h2 class="text-[11px] font-semibold">Perangkat Robot</h2><p class="text-[9px] text-[#89859d]">{{ props.deviceSummary.registered }} perangkat terdaftar · {{ props.deviceSummary.communicating ? `${props.deviceSummary.communicating} komunikasi tercatat` : 'belum ada komunikasi tercatat' }}</p></div>
                        <Link href="/devices" class="text-[9px] font-semibold text-[#7958d7]">Kelola perangkat →</Link>
                    </section>
                </div>
            </div>
        </div>

        <ModalForm :open="taskModal" title="Tambah Tugas" :fields="modalFields" :errors="taskForm.errors" :processing="taskForm.processing" @close="taskModal = false" @submit="addTask" />
    </AppLayout>
</template>
