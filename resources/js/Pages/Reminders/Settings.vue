<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import PageTitle from '../../Components/PageTitle.vue';
import ModalForm from '../../Components/ModalForm.vue';

const props = defineProps({
    settings: { type: Object, required: true },
    tasks: { type: Array, required: true },
    reminders: { type: Array, required: true },
});
const tasks = computed(() => props.tasks);
const reminders = computed(() => props.reminders);
const settingsForm = useForm({
    ...props.settings,
    timezone: Intl.DateTimeFormat().resolvedOptions().timeZone || props.settings.timezone || 'UTC',
});
const scheduleForm = useForm({ task_id: '', scheduled_at: '', channel: 'app' });
const reminderOpen = ref(false);
const editingReminder = ref(null);
const reminderInitial = ref({});
const offsets = [
    { value: 30, label: '30 menit sebelum tenggat' },
    { value: 60, label: '1 jam sebelum tenggat' },
    { value: 180, label: '3 jam sebelum tenggat' },
    { value: 1440, label: '1 hari sebelum tenggat' },
    { value: 2880, label: '2 hari sebelum tenggat' },
];
const times = Array.from({ length: 16 }, (_, index) => {
    const time = `${String(index + 6).padStart(2, '0')}:00`;
    return { value: time, label: time.replace(':', '.') };
});
const reminderFields = computed(() => [
    {
        name: 'task_id',
        label: 'Tugas',
        type: 'select',
        options: props.tasks.map((task) => ({ value: task.id, label: task.title })),
    },
    { name: 'scheduled_at', label: 'Tanggal dan waktu pengingat', type: 'datetime-local' },
    {
        name: 'channel',
        label: 'Saluran',
        type: 'select',
        options: [
            { value: 'app', label: 'Aplikasi' },
            { value: 'device', label: 'Perangkat (integrasi belum tersedia)' },
        ],
    },
]);
const previewTask = computed(() => props.tasks[0] || null);
const previewOffset = computed(() => offsets.find((offset) => offset.value === settingsForm.first_reminder_minutes)?.label || 'Belum diatur');

function saveSettings() {
    settingsForm.put('/reminder-settings', { preserveScroll: true });
}

function localDateTime(value) {
    const date = new Date(value);

    if (Number.isNaN(date.getTime())) {
        return '';
    }

    const pad = (part) => String(part).padStart(2, '0');
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function openCreateReminder() {
    editingReminder.value = null;
    reminderInitial.value = {};
    scheduleForm.reset();
    scheduleForm.clearErrors();
    scheduleForm.channel = 'app';
    scheduleForm.scheduled_at = '';
    reminderOpen.value = true;
}

function openEditReminder(reminder) {
    editingReminder.value = reminder;
    reminderInitial.value = {
        task_id: reminder.task_id,
        scheduled_at: localDateTime(reminder.scheduled_at),
        channel: reminder.channel,
    };
    scheduleForm.clearErrors();
    scheduleForm.task_id = reminder.task_id;
    scheduleForm.scheduled_at = localDateTime(reminder.scheduled_at);
    scheduleForm.channel = reminder.channel;
    reminderOpen.value = true;
}

function saveReminder(values) {
    scheduleForm.task_id = values.task_id;
    scheduleForm.scheduled_at = values.scheduled_at;
    scheduleForm.channel = values.channel;
    scheduleForm.transform((data) => ({
        ...data,
        scheduled_at: new Date(data.scheduled_at).toISOString(),
    }));

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            reminderOpen.value = false;
            editingReminder.value = null;
            scheduleForm.reset();
        },
    };

    if (editingReminder.value) {
        scheduleForm.put(`/reminders/${editingReminder.value.id}`, options);
    } else {
        scheduleForm.post('/reminders', options);
    }
}

function toggleReminder(reminder) {
    router.patch(`/reminders/${reminder.id}/enabled`, {}, { preserveScroll: true });
}

function deleteReminder(reminder) {
    if (window.confirm(`Hapus jadwal pengingat untuk "${reminder.task_title}"? Riwayatnya tetap disimpan.`)) {
        router.delete(`/reminders/${reminder.id}`, { preserveScroll: true });
    }
}

function scheduledAtLabel(value) {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function reminderStatus(reminder) {
    if (reminder.status === 'processed') {
        return 'Diproses backend';
    }

    if (reminder.status === 'cancelled') {
        return 'Dibatalkan';
    }

    if (reminder.status === 'failed') {
        return 'Gagal';
    }

    if (!settingsForm.enabled && reminder.status === 'pending') {
        return 'Pengingat global nonaktif';
    }

    return reminder.enabled ? 'Aktif' : 'Dinonaktifkan';
}
</script>

<template>
    <Head title="Pengaturan Pengingat" />
    <AppLayout>
        <div class="grid gap-3.5">
            <PageTitle title="Pengaturan Pengingat" subtitle="Atur kapan dan bagaimana Anda menerima pengingat.">
                <button class="button-primary" :disabled="settingsForm.processing" @click="saveSettings">
                    {{ settingsForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                </button>
            </PageTitle>

            <div class="grid items-start gap-3.5 md:grid-cols-[minmax(0,1.35fr)_minmax(230px,0.72fr)]">
                <div class="grid gap-3.5">
                    <section class="panel p-3.5 sm:p-4">
                        <h2 class="text-[12px] font-semibold">Pengingat Tugas</h2>
                        <div class="flex items-center justify-between border-b border-[#efedf5] py-3">
                            <div><p class="text-[10px] font-semibold">Aktifkan pengingat</p><p class="mt-1 text-[9px] text-[#89859d]">Ingatkan saya sebelum tenggat tugas.</p></div>
                            <button :aria-pressed="settingsForm.enabled" aria-label="Aktifkan pengingat" :class="['relative h-5 w-8 rounded-full transition-colors', settingsForm.enabled ? 'bg-[#7958d7]' : 'bg-[#d9d6e2]']" @click="settingsForm.enabled = !settingsForm.enabled"><span :class="['absolute top-0.5 size-4 rounded-full bg-white shadow-sm transition-all', settingsForm.enabled ? 'left-3.5' : 'left-0.5']"></span></button>
                        </div>
                        <div class="mt-3 grid gap-3">
                            <label class="block text-[9px] font-medium">Waktu pengingat pertama
                                <select v-model="settingsForm.first_reminder_minutes" class="form-control mt-1.5 min-h-9"><option :value="null" disabled>Pilih waktu pengingat</option><option v-for="offset in offsets" :key="offset.value" :value="offset.value">{{ offset.label }}</option></select>
                                <span v-if="settingsForm.errors.first_reminder_minutes" class="mt-1 block text-[9px] text-[#be596e]" role="alert">{{ settingsForm.errors.first_reminder_minutes }}</span>
                            </label>
                            <label class="block text-[9px] font-medium">Pengingat lanjutan
                                <select v-model="settingsForm.follow_up_minutes" class="form-control mt-1.5 min-h-9"><option :value="null" disabled>Pilih waktu pengingat</option><option v-for="offset in offsets" :key="offset.value" :value="offset.value">{{ offset.label }}</option></select>
                                <span v-if="settingsForm.errors.follow_up_minutes" class="mt-1 block text-[9px] text-[#be596e]" role="alert">{{ settingsForm.errors.follow_up_minutes }}</span>
                            </label>
                            <div class="grid grid-cols-2 gap-3">
                                <label class="block text-[9px] font-medium">Mulai
                                    <select v-model="settingsForm.quiet_hours_start" class="form-control mt-1.5 min-h-9"><option value="">Tidak diatur</option><option v-for="time in times" :key="time.value" :value="time.value">{{ time.label }}</option></select>
                                </label>
                                <label class="block text-[9px] font-medium">Selesai
                                    <select v-model="settingsForm.quiet_hours_end" class="form-control mt-1.5 min-h-9"><option value="">Tidak diatur</option><option v-for="time in times" :key="time.value" :value="time.value">{{ time.label }}</option></select>
                                </label>
                            </div>
                            <span v-if="settingsForm.errors.quiet_hours_start || settingsForm.errors.quiet_hours_end" class="text-[9px] text-[#be596e]" role="alert">{{ settingsForm.errors.quiet_hours_start || settingsForm.errors.quiet_hours_end }}</span>
                        </div>
                    </section>

                    <section class="panel p-3.5 sm:p-4">
                        <h2 class="text-[12px] font-semibold">Saluran Pengingat</h2>
                        <div class="flex items-center justify-between border-b border-[#efedf5] py-3">
                            <div><p class="text-[10px] font-semibold">Notifikasi aplikasi</p><p class="mt-1 text-[9px] text-[#89859d]">Preferensi saluran; notifikasi aplikasi belum dikirim backend.</p></div>
                            <button aria-label="Aktifkan notifikasi aplikasi" :aria-pressed="settingsForm.app_channel_enabled" :class="['relative h-5 w-8 rounded-full transition-colors', settingsForm.app_channel_enabled ? 'bg-[#7958d7]' : 'bg-[#d9d6e2]']" @click="settingsForm.app_channel_enabled = !settingsForm.app_channel_enabled"><span :class="['absolute top-0.5 size-4 rounded-full bg-white shadow-sm transition-all', settingsForm.app_channel_enabled ? 'left-3.5' : 'left-0.5']"></span></button>
                        </div>
                        <div class="flex items-center justify-between border-b border-[#efedf5] py-3">
                            <div><p class="text-[10px] font-semibold">Robot pengingat</p><p class="mt-1 text-[9px] text-[#89859d]">Gunakan perangkat yang terhubung untuk mengingatkan tugas.</p></div>
                            <button aria-label="Aktifkan Robot pengingat" :aria-pressed="settingsForm.device_channel_enabled" :class="['relative h-5 w-8 rounded-full transition-colors', settingsForm.device_channel_enabled ? 'bg-[#7958d7]' : 'bg-[#d9d6e2]']" @click="settingsForm.device_channel_enabled = !settingsForm.device_channel_enabled"><span :class="['absolute top-0.5 size-4 rounded-full bg-white shadow-sm transition-all', settingsForm.device_channel_enabled ? 'left-3.5' : 'left-0.5']"></span></button>
                        </div>
                        <div v-if="settingsForm.device_channel_enabled" class="rounded-md bg-[#fff1df] px-3 py-2.5 text-[9px] leading-4 text-[#b66b24]">Preferensi tersimpan. Backend belum mengirim atau mengonfirmasi pengingat ke perangkat.</div>
                    </section>
                </div>

                <aside class="panel p-3.5 sm:p-4">
                    <h2 class="text-[12px] font-semibold">Pratinjau Pengingat</h2>
                    <p class="mt-3 text-[9px] text-[#89859d]">Pratinjau isi pengingat.</p>
                    <article class="mt-3 rounded-xl border border-[#eeeaf5] p-3">
                        <span class="rounded-md bg-[#eee8ff] px-2 py-1 text-[8px] font-medium text-[#7253d3]">Ingatin</span>
                        <h3 class="mt-2 text-[12px] font-semibold">Tenggat tugas mendekat</h3>
                        <p class="mt-2 text-[10px] font-semibold">{{ previewTask?.title || 'Belum ada tugas untuk ditampilkan' }}</p>
                        <p v-if="previewTask" class="mt-1 text-[9px] text-[#89859d]">Tugas tersimpan di akun Anda</p>
                        <p class="mt-2 border-t border-[#efedf5] pt-2 text-[9px] text-[#7958d7]">Pengingat: {{ previewOffset }}</p>
                    </article>
                    <div class="mt-3 rounded-xl bg-[#eee8ff] p-3">
                        <h3 class="text-[10px] font-semibold text-[#7958d7]">Waktu Tenang</h3>
                        <p class="mt-1 text-[9px] leading-4 text-[#89859d]">Pengingat di luar jam aktif akan menunggu jadwal berikutnya.</p>
                    </div>
                    <div class="mt-3 flex items-center justify-between">
                        <div><p class="text-[10px] font-semibold">Hanya hari kuliah</p><p class="mt-1 text-[9px] text-[#89859d]">Jadwal akhir pekan akan ditunda</p></div>
                        <button aria-label="Pengingat hanya hari kuliah" :aria-pressed="settingsForm.weekdays_only" :class="['relative h-5 w-8 rounded-full transition-colors', settingsForm.weekdays_only ? 'bg-[#7958d7]' : 'bg-[#d9d6e2]']" @click="settingsForm.weekdays_only = !settingsForm.weekdays_only"><span :class="['absolute top-0.5 size-4 rounded-full bg-white shadow-sm transition-all', settingsForm.weekdays_only ? 'left-3.5' : 'left-0.5']"></span></button>
                    </div>
                </aside>
            </div>

            <section class="panel p-3.5 sm:p-4">
                <header class="flex flex-wrap items-center justify-between gap-2">
                    <div><h2 class="text-[12px] font-semibold">Jadwal Pengingat Tugas</h2><p class="mt-1 text-[9px] text-[#89859d]">Preferensi di atas tidak membuat jadwal otomatis. Waktu mengikuti zona perangkat ini; proses backend tidak berarti pengingat telah dikirim atau dibunyikan.</p></div>
                    <button class="button-primary" :disabled="tasks.length === 0" @click="openCreateReminder">Tambah Jadwal</button>
                </header>
                <div v-if="reminders.length" class="mt-3 divide-y divide-[#efedf5]">
                    <article v-for="reminder in reminders" :key="reminder.id" class="flex flex-wrap items-center gap-2 py-3">
                        <div class="min-w-0 flex-1">
                            <h3 class="truncate text-[10px] font-semibold">{{ reminder.task_title }}</h3>
                            <p class="mt-1 text-[9px] text-[#89859d]">{{ scheduledAtLabel(reminder.scheduled_at) }} · {{ reminder.channel === 'device' ? 'Perangkat (belum dikirim)' : 'Aplikasi (belum dikirim)' }}</p>
                        </div>
                        <span class="rounded-md bg-[#eee8ff] px-2 py-1 text-[8px] font-medium text-[#7253d3]">{{ reminderStatus(reminder) }}</span>
                        <div class="flex gap-1">
                            <button v-if="reminder.status === 'pending'" class="button-secondary px-2 py-1 text-[9px]" @click="openEditReminder(reminder)">Edit</button>
                            <button v-if="reminder.status === 'pending'" class="button-secondary px-2 py-1 text-[9px]" @click="toggleReminder(reminder)">{{ reminder.enabled ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            <button class="button-secondary px-2 py-1 text-[9px]" @click="deleteReminder(reminder)">Hapus</button>
                        </div>
                    </article>
                </div>
                <div v-else class="py-7 text-center">
                    <p class="text-[10px] font-semibold text-[#514d66]">Belum ada jadwal pengingat.</p>
                    <p class="mt-1 text-[9px] text-[#89859d]">{{ tasks.length ? 'Tambahkan jadwal untuk salah satu tugas Anda.' : 'Tambahkan tugas yang belum selesai terlebih dahulu.' }}</p>
                </div>
            </section>
        </div>
        <ModalForm
            :open="reminderOpen"
            :title="editingReminder ? 'Edit Jadwal Pengingat' : 'Tambah Jadwal Pengingat'"
            :fields="reminderFields"
            :initial="reminderInitial"
            :errors="scheduleForm.errors"
            :processing="scheduleForm.processing"
            @close="reminderOpen = false"
            @submit="saveReminder"
        />
    </AppLayout>
</template>
