<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '../Layouts/AppLayout.vue';
import Icon from '../Components/Icon.vue';
import ModalForm from '../Components/ModalForm.vue';
import PageTitle from '../Components/PageTitle.vue';
import RobotIllustration from '../Components/RobotIllustration.vue';

const props = defineProps({
    devices: { type: Array, required: true },
});
const devices = computed(() => props.devices);
const addOpen = ref(false);
const editingDevice = ref(null);
const deviceInitial = ref({});
const deviceForm = useForm({ name: '', type: '' });
const deviceFields = [
    { name: 'name', label: 'Nama perangkat' },
    { name: 'type', label: 'Jenis perangkat (opsional)', required: false },
];

function openAdd() {
    editingDevice.value = null;
    deviceInitial.value = {};
    deviceForm.reset();
    deviceForm.clearErrors();
    addOpen.value = true;
}

function openEdit(device) {
    editingDevice.value = device;
    deviceInitial.value = { name: device.name, type: device.type || '' };
    deviceForm.clearErrors();
    addOpen.value = true;
}

function saveDevice(values) {
    deviceForm.name = values.name;
    deviceForm.type = values.type || null;

    const options = {
        preserveScroll: true,
        onSuccess: () => {
            addOpen.value = false;
            editingDevice.value = null;
            deviceForm.reset();
        },
    };

    if (editingDevice.value) {
        deviceForm.put(`/devices/${editingDevice.value.id}`, options);
    } else {
        deviceForm.post('/devices', options);
    }
}

function toggleDevice(device) {
    router.patch(`/devices/${device.id}/status`, {}, { preserveScroll: true });
}

function deviceStatus(device) {
    if (device.revoked_at) {
        return 'Dinonaktifkan';
    }

    return device.last_seen_at ? 'Komunikasi tercatat' : 'Belum diketahui';
}

function dateLabel(value) {
    if (!value) {
        return '—';
    }

    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}
</script>

<template>
    <Head title="Perangkat Robot" />
    <AppLayout>
        <div class="grid gap-3.5">
            <PageTitle title="Perangkat Robot" subtitle="Kelola koneksi robot pengingat Ingatin.">
                <button class="button-primary" @click="openAdd"><Icon name="plus" size="13" />Tambah Perangkat</button>
            </PageTitle>

            <div class="flex gap-2.5 rounded-xl bg-[#fff1df] px-3.5 py-3 text-[#b66b24] sm:px-4">
                <Icon name="alert" size="18" class="mt-0.5 shrink-0" />
                <div><p class="text-[10px] font-semibold">Status koneksi belum tersedia</p><p class="mt-0.5 text-[9px]">Perangkat tetap berstatus belum diketahui sampai backend menerima komunikasi nyata. Identitas perangkat bukan kredensial autentikasi.</p></div>
            </div>

            <div class="grid items-start gap-3.5 md:grid-cols-2">
                <template v-if="devices.length">
                    <section v-for="device in devices" :key="device.id" class="panel p-4 sm:p-5">
                        <header class="flex items-start justify-between gap-2">
                            <div><h2 class="text-[14px] font-semibold">{{ device.name }}</h2><p class="text-[9px] text-[#89859d]">Perangkat pengingat · {{ device.type || 'tipe belum ditentukan' }}</p></div>
                            <span class="rounded-md bg-[#fff1df] px-2 py-1 text-[8px] font-medium text-[#b66b24]">{{ deviceStatus(device) }}</span>
                        </header>
                        <div class="my-1 flex justify-center"><RobotIllustration /></div>
                        <dl class="space-y-2.5 text-[9px]">
                            <div class="flex justify-between gap-3"><dt class="shrink-0 text-[#89859d]">Identitas perangkat</dt><dd class="break-all text-right font-medium">{{ device.device_identifier }}</dd></div>
                            <div class="flex justify-between"><dt class="text-[#89859d]">Status koneksi</dt><dd class="font-medium text-[#b66b24]">{{ deviceStatus(device) }}</dd></div>
                            <div class="flex justify-between"><dt class="text-[#89859d]">Jaringan</dt><dd class="font-medium">{{ device.last_ip_address || 'Belum dilaporkan' }}</dd></div>
                            <div class="flex justify-between"><dt class="text-[#89859d]">Komunikasi terakhir</dt><dd class="font-medium">{{ dateLabel(device.last_seen_at) }}</dd></div>
                        </dl>
                        <div class="mt-4 flex flex-wrap gap-2">
                            <button class="button-secondary" @click="openEdit(device)">Edit</button>
                            <button class="button-secondary" @click="toggleDevice(device)">{{ device.revoked_at ? 'Aktifkan' : 'Nonaktifkan' }}</button>
                        </div>
                    </section>
                </template>
                <section v-else class="panel flex min-h-48 flex-col items-center justify-center p-4 text-center sm:p-5">
                    <RobotIllustration />
                    <h2 class="mt-2 text-[12px] font-semibold">Belum ada perangkat terdaftar</h2>
                    <p class="mt-1 text-[9px] text-[#89859d]">Perangkat dapat didaftarkan tanpa memilih platform tertentu.</p>
                </section>

                <section class="panel p-4 sm:p-5">
                    <h2 class="text-[14px] font-semibold">Hubungkan Robot</h2>
                    <p class="mt-1 text-[9px] text-[#89859d]">Komunikasi perangkat disiapkan terpisah dari pendaftaran perangkat.</p>
                    <ol class="mt-3">
                        <li v-for="(step, index) in [
                            ['Siapkan perangkat', 'Nyalakan perangkat dan pastikan daya tersedia.'],
                            ['Hubungkan jaringan', 'Sambungkan perangkat ke jaringan Wi-Fi.'],
                            ['Daftarkan perangkat', 'Identitas unik tersimpan di akun Anda.'],
                            ['Aktifkan integrasi API', 'Autentikasi dan heartbeat perangkat belum tersedia pada tahap ini.'],
                        ]" :key="step[0]" class="flex gap-3 border-b border-[#efedf5] py-3 last:border-0">
                            <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-[#eee8ff] text-[9px] font-semibold text-[#7958d7]">{{ index + 1 }}</span>
                            <div><h3 class="text-[10px] font-semibold">{{ step[0] }}</h3><p class="mt-1 text-[9px] text-[#89859d]">{{ step[1] }}</p></div>
                        </li>
                    </ol>
                </section>
            </div>

            <section class="panel p-3.5 sm:p-4">
                <h2 class="text-[12px] font-semibold">Kesiapan Pengingat</h2>
                <div class="mt-3 grid gap-3 sm:grid-cols-3">
                    <div><p class="text-[9px] text-[#89859d]">Perangkat terdaftar</p><p class="mt-1 text-[10px] font-semibold">{{ devices.length }}</p></div>
                    <div><p class="text-[9px] text-[#89859d]">Komunikasi aktual</p><p class="mt-1 text-[10px] font-semibold text-[#b66b24]">{{ devices.some((device) => device.last_seen_at) ? 'Tercatat' : 'Belum ada data' }}</p></div>
                    <div><p class="text-[9px] text-[#89859d]">Pengiriman pengingat</p><p class="mt-1 text-[10px] font-semibold text-[#b66b24]">Belum diintegrasikan</p></div>
                </div>
            </section>
        </div>
        <ModalForm
            :open="addOpen"
            :title="editingDevice ? 'Edit Perangkat' : 'Tambah Perangkat'"
            :fields="deviceFields"
            :initial="deviceInitial"
            :errors="deviceForm.errors"
            :processing="deviceForm.processing"
            @close="addOpen = false"
            @submit="saveDevice"
        />
    </AppLayout>
</template>
