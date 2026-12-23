<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';
import Icon from '../Components/Icon.vue';
import ModalForm from '../Components/ModalForm.vue';
import PageTitle from '../Components/PageTitle.vue';

const props = defineProps({
    courses: { type: Array, default: () => [] },
    nearestTasks: { type: Array, default: () => [] },
    taskSummary: { type: Object, default: () => ({ total: 0, completed: 0 }) },
});
const formOpen = ref(false);
const editing = ref(null);
const courseForm = useForm({ name: '', code: '', lecturer: '', semester: '' });
const colors = { purple: 'bg-[#f0eaff] text-[#7958d7]', orange: 'bg-[#fff1df] text-[#bd7128]', blue: 'bg-[#edf2ff] text-[#5d7ccb]' };
const fields = [
    { name: 'name', label: 'Nama mata kuliah' },
    { name: 'code', label: 'Kode mata kuliah', required: false },
    { name: 'lecturer', label: 'Dosen pengampu', required: false },
    { name: 'semester', label: 'Semester', required: false },
];
const completion = computed(() => props.taskSummary.total
    ? Math.round(props.taskSummary.completed / props.taskSummary.total * 100)
    : 0);

function openCourse(course = null) {
    editing.value = course ? { ...course } : null;
    courseForm.reset();
    courseForm.clearErrors();
    if (course) {
        for (const field of fields) {
            courseForm[field.name] = course[field.name] ?? '';
        }
    }
    formOpen.value = true;
}

function saveCourse(values) {
    Object.assign(courseForm, values);
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            formOpen.value = false;
            editing.value = null;
            courseForm.reset();
        },
    };

    if (editing.value) {
        courseForm.put(`/courses/${editing.value.id}`, options);
    } else {
        courseForm.post('/courses', options);
    }
}

function removeCourse(course) {
    router.delete(`/courses/${course.id}`, { preserveScroll: true });
}
</script>

<template>
    <Head title="Mata Kuliah" />
    <AppLayout>
        <div class="grid gap-3.5">
            <PageTitle title="Mata Kuliah" subtitle="Pantau tugas dan progres setiap mata kuliah.">
                <button class="button-primary" @click="openCourse()"><Icon name="plus" size="13" />Tambah Mata Kuliah</button>
            </PageTitle>

            <section class="grid gap-3 sm:grid-cols-2 md:grid-cols-3">
                <article v-for="course in props.courses" :key="course.id" class="panel p-3.5 sm:p-4">
                    <header class="flex items-start justify-between">
                        <span :class="['flex size-9 items-center justify-center rounded-lg', colors[course.color] || colors.purple]"><Icon name="book" size="17" /></span>
                        <div class="relative flex gap-1">
                            <button class="rounded-md p-1.5 text-[#89859d] hover:bg-[#f5f2fc]" :aria-label="`Edit ${course.name}`" @click="openCourse(course)"><Icon name="edit" size="14" /></button>
                            <button class="rounded-md p-1.5 text-[#89859d] hover:bg-[#fff1f2] hover:text-[#be596e]" :aria-label="`Hapus ${course.name}`" @click="removeCourse(course)"><Icon name="more" size="15" /></button>
                        </div>
                    </header>
                    <h2 class="mt-3 min-h-[38px] text-[13px] font-semibold leading-[1.4]">{{ course.name }}</h2>
                    <span class="mt-2 inline-flex rounded-md bg-[#eee8ff] px-2 py-1 text-[8px] font-medium text-[#7253d3]">{{ course.semester || course.code || 'Semester belum diatur' }}</span>
                    <div class="mt-3 grid grid-cols-2 border-t border-[#efedf5] pt-3">
                        <div><p class="text-[17px] font-semibold">{{ course.tasks_count }}</p><p class="text-[8px] text-[#89859d]">Total tugas</p></div>
                        <div><p class="text-[17px] font-semibold text-[#38866f]">{{ course.completed_tasks_count }}</p><p class="text-[8px] text-[#89859d]">Selesai</p></div>
                    </div>
                    <div class="mt-3 flex justify-between text-[8px] text-[#89859d]"><span>Progres</span><strong class="text-[#7958d7]">{{ course.tasks_count ? Math.round(course.completed_tasks_count / course.tasks_count * 100) : 0 }}%</strong></div>
                    <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-[#eee8ff]"><div class="h-full rounded-full bg-[#7958d7]" :style="{ width: `${course.tasks_count ? course.completed_tasks_count / course.tasks_count * 100 : 0}%` }"></div></div>
                    <Link :href="`/tasks?course_id=${course.id}`" class="button-secondary mt-3 min-h-7">Lihat tugas <Icon name="right" size="12" /></Link>
                </article>
                <div v-if="props.courses.length === 0" class="panel col-span-full p-8 text-center text-[10px] text-[#89859d]">Belum ada mata kuliah. Tambahkan mata kuliah pertama.</div>
            </section>

            <section class="panel p-3.5 sm:p-4">
                <h2 class="text-[12px] font-semibold">Tugas Terdekat</h2>
                <div v-for="task in props.nearestTasks" :key="task.id" class="flex flex-wrap items-center gap-2 border-b border-[#efedf5] py-2.5 last:border-0">
                    <div class="min-w-[150px] flex-1"><p class="text-[10px] font-semibold">{{ task.title }}</p><p class="mt-0.5 text-[8px] text-[#89859d]">{{ task.course_name || 'Tanpa mata kuliah' }}</p></div>
                    <span class="rounded-md bg-[#eee8ff] px-2 py-1 text-[8px] text-[#7253d3]">{{ new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(`${task.due_date}T00:00:00`)) }}</span>
                    <Link href="/tasks" class="button-secondary min-h-7">Lihat detail <Icon name="right" size="12" /></Link>
                </div>
                <p v-if="props.nearestTasks.length === 0" class="py-5 text-[9px] text-[#89859d]">Belum ada tugas untuk ditampilkan.</p>
            </section>
            <section class="panel p-3.5 sm:p-4">
                <div class="flex justify-between"><div><h2 class="text-[12px] font-semibold">Progres Semua Mata Kuliah</h2><p class="text-[9px] text-[#89859d]">{{ props.taskSummary.total ? `${props.taskSummary.completed} dari ${props.taskSummary.total} tugas sudah diselesaikan.` : 'Belum ada tugas untuk menghitung progres.' }}</p></div><strong class="text-[16px] text-[#7958d7]">{{ props.taskSummary.total ? `${completion}%` : '—' }}</strong></div>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-[#eee8ff]"><div class="h-full rounded-full bg-[#7958d7]" :style="{ width: `${completion}%` }"></div></div>
            </section>
        </div>
        <ModalForm :open="formOpen" :title="editing ? 'Edit Mata Kuliah' : 'Tambah Mata Kuliah'" :fields="fields" :initial="editing || {}" :errors="courseForm.errors" :processing="courseForm.processing" @close="formOpen = false" @submit="saveCourse" />
    </AppLayout>
</template>
