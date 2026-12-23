<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Icon from '../../Components/Icon.vue';
import ModalForm from '../../Components/ModalForm.vue';
import PageTitle from '../../Components/PageTitle.vue';
import StatCard from '../../Components/StatCard.vue';
import { formatDate } from '../../data/state';

const props = defineProps({
    tasks: { type: Array, default: () => [] },
    courses: { type: Array, default: () => [] },
    filters: { type: Object, default: () => ({}) },
    counts: { type: Object, default: () => ({ total: 0, pending: 0, completed: 0 }) },
    totalFiltered: { type: Number, default: 0 },
});
const search = ref(props.filters.search || '');
const selectedCourse = ref(props.filters.course_id || '');
const selectedPriority = ref(props.filters.priority || '');
const selectedStatus = ref(props.filters.status || '');
const sort = ref(props.filters.sort || 'asc');
const formOpen = ref(false);
const editing = ref(null);
const details = ref(null);
const taskForm = useForm({
    title: '',
    course_id: '',
    description: '',
    due_date: '',
    due_time: '',
    priority: 'medium',
});
const fields = computed(() => [
    { name: 'title', label: 'Nama tugas' },
    {
        name: 'course_id',
        label: 'Mata kuliah',
        type: 'select',
        required: false,
        options: [
            { value: '', label: 'Tanpa mata kuliah' },
            ...props.courses.map((course) => ({ value: course.id, label: course.name })),
        ],
    },
    { name: 'description', label: 'Deskripsi', type: 'textarea', required: false },
    { name: 'due_date', label: 'Tenggat', type: 'date' },
    {
        name: 'priority',
        label: 'Prioritas',
        type: 'select',
        options: [
            { value: 'high', label: 'Tinggi' },
            { value: 'medium', label: 'Sedang' },
            { value: 'low', label: 'Rendah' },
        ],
    },
]);
const activeTab = computed(() => selectedStatus.value === 'completed'
    ? 'Selesai'
    : selectedStatus.value === 'pending' ? 'Belum Selesai' : 'Semua');
let filterTimer;

function applyFilters() {
    const filters = {
        search: search.value.trim(),
        course_id: selectedCourse.value,
        status: selectedStatus.value,
        priority: selectedPriority.value,
        sort: sort.value,
    };

    router.get('/tasks', Object.fromEntries(
        Object.entries(filters).filter(([key, value]) => key === 'sort' || value !== ''),
    ), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

watch([search, selectedCourse, selectedPriority, selectedStatus, sort], () => {
    clearTimeout(filterTimer);
    filterTimer = setTimeout(applyFilters, search.value ? 300 : 0);
});

onBeforeUnmount(() => clearTimeout(filterTimer));

function setStatus(status) {
    selectedStatus.value = status;
}

function openCreate() {
    editing.value = null;
    taskForm.reset();
    taskForm.clearErrors();
    formOpen.value = true;
}

function openEdit(task) {
    editing.value = task;
    taskForm.reset();
    taskForm.clearErrors();
    for (const field of fields.value) {
        taskForm[field.name] = task[field.name] ?? '';
    }
    formOpen.value = true;
}

function saveTask(values) {
    Object.assign(taskForm, values);
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            formOpen.value = false;
            editing.value = null;
            taskForm.reset();
        },
    };

    if (editing.value) {
        taskForm.put(`/tasks/${editing.value.id}`, options);
    } else {
        taskForm.post('/tasks', options);
    }
}

function updateStatus(task, completed) {
    router.patch(`/tasks/${task.id}/status`, {
        status: completed ? 'completed' : 'pending',
    }, { preserveScroll: true });
}

function removeTask(task) {
    router.delete(`/tasks/${task.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            details.value = null;
        },
    });
}

function priorityLabel(priority) {
    return priority === 'high' ? 'Tinggi' : priority === 'medium' ? 'Sedang' : 'Rendah';
}

function priorityClass(priority) {
    return priority === 'high'
        ? 'bg-[#ffedf0] text-[#be596e]'
        : priority === 'medium' ? 'bg-[#fff1df] text-[#bd7128]' : 'bg-[#edf2ff] text-[#5d7ccb]';
}
</script>

<template>
    <Head title="Daftar Tugas" />
    <AppLayout>
        <div class="grid min-w-0 grid-cols-1 gap-3.5">
            <PageTitle title="Daftar Tugas" subtitle="Semua tugas kuliah, tersusun dalam satu tempat.">
                <button class="button-primary" @click="openCreate"><Icon name="plus" size="13" />Tambah Tugas</button>
            </PageTitle>

            <section class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                <StatCard label="Total Tugas" :value="props.counts.total" tone="purple" />
                <StatCard label="Belum Selesai" :value="props.counts.pending" tone="orange" />
                <StatCard label="Tugas Selesai" :value="props.counts.completed" tone="green" />
            </section>

            <section class="panel p-3 sm:p-3.5">
                <div class="grid min-w-0 grid-cols-1 gap-2 sm:grid-cols-[minmax(160px,1fr)_auto_auto]">
                    <label class="relative">
                        <Icon name="search" size="12" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-[#89859d]" />
                        <input v-model="search" aria-label="Cari tugas" placeholder="Cari tugas atau mata kuliah..." class="form-control min-h-8 pl-8 text-[10px]" />
                    </label>
                    <select v-model="selectedCourse" aria-label="Filter mata kuliah" class="form-control min-h-8 text-[10px]"><option value="">Semua mata kuliah</option><option v-for="course in props.courses" :key="course.id" :value="course.id">{{ course.name }}</option></select>
                    <select v-model="selectedPriority" aria-label="Filter prioritas" class="form-control min-h-8 text-[10px]"><option value="">Prioritas</option><option value="high">Tinggi</option><option value="medium">Sedang</option><option value="low">Rendah</option></select>
                    <select v-model="sort" aria-label="Urutkan tenggat" class="form-control min-h-8 text-[10px] sm:col-span-3"><option value="asc">Deadline terdekat</option><option value="desc">Deadline terjauh</option></select>
                </div>
                <div class="mt-2.5 flex gap-4 border-b border-[#efedf5] text-[9px]">
                    <button v-for="tab in ['Semua', 'Belum Selesai', 'Selesai']" :key="tab" :class="['border-b-2 pb-2', activeTab === tab ? 'border-[#7958d7] font-semibold text-[#7958d7]' : 'border-transparent text-[#89859d]']" @click="setStatus(tab === 'Semua' ? '' : tab === 'Selesai' ? 'completed' : 'pending')">
                        {{ tab }} ({{ tab === 'Semua' ? props.counts.total : tab === 'Belum Selesai' ? props.counts.pending : props.counts.completed }})
                    </button>
                </div>

                <div class="mt-2 overflow-x-auto">
                    <table class="w-full min-w-[620px] border-collapse text-left">
                        <thead><tr class="text-[8px] uppercase text-[#77738d]"><th class="py-2 font-medium">Tugas</th><th class="py-2 font-medium">Mata Kuliah</th><th class="py-2 font-medium">Tenggat</th><th class="py-2 font-medium">Prioritas</th><th class="py-2 font-medium">Status</th><th class="py-2"></th></tr></thead>
                        <tbody>
                            <tr v-for="task in props.tasks" :key="task.id" class="border-t border-[#efedf5] text-[9px] hover:bg-[#fcfbfe]">
                                <td class="py-2"><label class="flex cursor-pointer items-center gap-1.5"><input :checked="task.status === 'completed'" type="checkbox" class="accent-[#7958d7]" :aria-label="`Tandai ${task.title} ${task.status === 'completed' ? 'belum selesai' : 'selesai'}`" @change="updateStatus(task, $event.target.checked)" /><button :class="task.status === 'completed' ? 'text-[#89859d] line-through' : 'font-medium text-[#302d45]'" @click="details = task">{{ task.title }}</button></label></td>
                                <td class="py-2 text-[#89859d]">{{ task.course_name || 'Tanpa mata kuliah' }}</td><td class="py-2 text-[#89859d]">{{ formatDate(task.due_date) }}</td>
                                <td class="py-2"><span :class="['rounded-md px-2 py-1 text-[8px] font-medium', priorityClass(task.priority)]">{{ priorityLabel(task.priority) }}</span></td>
                                <td class="py-2"><span :class="['rounded-md px-2 py-1 text-[8px]', task.status === 'completed' ? 'bg-[#e4f5ef] text-[#38866f]' : 'bg-[#eee8ff] text-[#7253d3]']">{{ task.status === 'completed' ? 'Selesai' : 'Belum Selesai' }}</span></td>
                                <td class="py-2"><button aria-label="Edit tugas" class="rounded p-1 text-[#89859d] hover:bg-[#eee8ff] hover:text-[#7253d3]" @click="openEdit(task)"><Icon name="edit" size="13" /></button></td>
                            </tr>
                            <tr v-if="props.tasks.length === 0"><td colspan="6" class="py-8 text-center text-[10px] text-[#89859d]">{{ props.counts.total ? 'Tidak ada tugas yang cocok dengan pencarian.' : 'Belum ada tugas. Tambahkan tugas untuk mulai mengelola tenggat.' }}</td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-[9px] text-[#89859d]">Menampilkan {{ props.tasks.length }} dari {{ props.totalFiltered }} tugas sesuai filter ({{ props.counts.total }} total tugas).</p>
            </section>
        </div>

        <ModalForm :open="formOpen" :title="editing ? 'Edit Tugas' : 'Tambah Tugas'" :fields="fields" :initial="editing || { priority: 'medium' }" :errors="taskForm.errors" :processing="taskForm.processing" @close="formOpen = false" @submit="saveTask" />
        <Teleport to="body">
            <div v-if="details" class="fixed inset-0 z-40 flex items-center justify-center bg-[#211b38]/35 p-4" @click.self="details = null">
                <section class="w-full max-w-[410px] rounded-2xl bg-white p-5 shadow-xl" role="dialog" aria-modal="true">
                    <header class="flex items-start justify-between"><div><p class="text-[9px] text-[#89859d]">Detail tugas</p><h2 class="mt-1 text-[17px] font-semibold">{{ details.title }}</h2></div><button aria-label="Tutup" class="text-[#89859d]" @click="details = null"><Icon name="close" /></button></header>
                    <dl class="mt-5 grid grid-cols-2 gap-4 text-[10px]"><div><dt class="text-[#89859d]">Mata kuliah</dt><dd class="mt-1 font-medium">{{ details.course_name || 'Tanpa mata kuliah' }}</dd></div><div><dt class="text-[#89859d]">Tenggat</dt><dd class="mt-1 font-medium">{{ formatDate(details.due_date) }}</dd></div><div><dt class="text-[#89859d]">Prioritas</dt><dd class="mt-1 font-medium">{{ priorityLabel(details.priority) }}</dd></div><div><dt class="text-[#89859d]">Status</dt><dd class="mt-1 font-medium">{{ details.status === 'completed' ? 'Selesai' : 'Belum Selesai' }}</dd></div></dl>
                    <p v-if="details.description" class="mt-4 whitespace-pre-line text-[10px] leading-5 text-[#77738d]">{{ details.description }}</p>
                    <footer class="mt-6 flex justify-between"><button class="text-[10px] font-medium text-[#be596e]" @click="removeTask(details)">Hapus tugas</button><button class="button-primary" @click="openEdit(details); details = null">Edit tugas</button></footer>
                </section>
            </div>
        </Teleport>
    </AppLayout>
</template>
