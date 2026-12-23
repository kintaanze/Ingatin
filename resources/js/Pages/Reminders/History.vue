<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '../../Layouts/AppLayout.vue';
import Icon from '../../Components/Icon.vue';
import PageTitle from '../../Components/PageTitle.vue';
import StatCard from '../../Components/StatCard.vue';

const props = defineProps({
    history: { type: Object, required: true },
    counts: { type: Object, required: true },
    filters: { type: Object, required: true },
});
const search = ref(props.filters.search);
const statusFilter = ref(props.filters.status);
const monthFilter = ref(props.filters.month);
const statuses = [
    { value: 'scheduled', label: 'Dijadwalkan' },
    { value: 'rescheduled', label: 'Dijadwalkan ulang' },
    { value: 'paused', label: 'Dinonaktifkan' },
    { value: 'processing', label: 'Sedang diproses' },
    { value: 'processed', label: 'Diproses backend' },
    { value: 'sent', label: 'Terkirim' },
    { value: 'device_confirmed', label: 'Dikonfirmasi perangkat' },
    { value: 'failed', label: 'Gagal' },
    { value: 'cancelled', label: 'Dibatalkan' },
];
let filterTimeout;
const monthOptions = computed(() => Array.from({ length: 12 }, (_, index) => {
    const date = new Date();
    date.setDate(1);
    date.setMonth(date.getMonth() - index);

    return {
        value: monthKey(date),
        label: new Intl.DateTimeFormat('id-ID', { month: 'long', year: 'numeric' }).format(date),
    };
}));
const statusLabels = Object.fromEntries(statuses.map((status) => [status.value, status.label]));

function monthKey(date) {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}`;
}

function statusLabel(status) {
    return statusLabels[status] || status;
}

function statusTone(status) {
    if (['sent', 'device_confirmed'].includes(status)) {
        return 'bg-[#e4f5ef] text-[#38866f]';
    }

    if (status === 'processed') {
        return 'bg-[#eee8ff] text-[#7253d3]';
    }

    if (['failed', 'cancelled'].includes(status)) {
        return 'bg-[#ffedf0] text-[#be596e]';
    }

    return 'bg-[#fff1df] text-[#bd7128]';
}

function dateLabel(value) {
    return new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

watch([search, statusFilter, monthFilter], () => {
    clearTimeout(filterTimeout);
    filterTimeout = setTimeout(() => {
        router.get('/reminders/history', {
            search: search.value,
            status: statusFilter.value,
            month: monthFilter.value,
        }, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['history', 'counts', 'filters'],
        });
    }, 250);
});

onBeforeUnmount(() => clearTimeout(filterTimeout));
</script>

<template>
    <Head title="Riwayat Pengingat" />
    <AppLayout>
        <div class="grid gap-3.5">
            <PageTitle title="Riwayat Pengingat" subtitle="Tinjau aktivitas pengingat tugas Anda." />
            <div class="flex flex-wrap items-center gap-2 rounded-lg bg-[#eee8ff] px-3 py-2.5 text-[9px] text-[#7958d7]"><strong>Status riwayat</strong><span>Diproses backend tidak berarti telah dikirim atau dijalankan perangkat.</span></div>
            <section class="grid gap-2.5 sm:grid-cols-3">
                <StatCard label="Total Aktivitas" :value="counts.total" tone="purple" />
                <StatCard label="Diproses Backend" :value="counts.processed" tone="orange" />
                <StatCard label="Terkirim" :value="counts.sent" tone="green" />
            </section>

            <section class="panel p-3.5 sm:p-4">
                <div class="grid min-w-0 grid-cols-1 gap-2 sm:grid-cols-[minmax(160px,1fr)_auto_auto]">
                    <label class="relative">
                        <Icon name="search" size="12" class="absolute left-2.5 top-1/2 -translate-y-1/2 text-[#89859d]" />
                        <input v-model="search" aria-label="Cari pengingat" placeholder="Cari pengingat..." class="form-control min-h-8 pl-8 text-[10px]" />
                    </label>
                    <select v-model="statusFilter" aria-label="Filter status" class="form-control min-h-8 text-[10px]"><option value="">Semua status</option><option v-for="status in statuses" :key="status.value" :value="status.value">{{ status.label }}</option></select>
                    <select v-model="monthFilter" aria-label="Filter bulan" class="form-control min-h-8 text-[10px]"><option v-for="month in monthOptions" :key="month.value" :value="month.value">{{ month.label }}</option></select>
                </div>

                <div class="mt-3">
                    <article v-for="item in history.data" :key="item.id" class="flex items-center gap-2.5 border-t border-[#efedf5] py-3">
                        <span :class="['flex size-8 shrink-0 items-center justify-center rounded-lg', statusTone(item.status)]"><Icon :name="['sent', 'device_confirmed', 'processed'].includes(item.status) ? 'check' : 'clock'" size="14" /></span>
                        <div class="min-w-0 flex-1">
                            <h2 class="truncate text-[10px] font-semibold">{{ item.task }}</h2>
                            <p class="mt-1 text-[8px] text-[#89859d]">{{ dateLabel(item.date) }} · {{ item.channel === 'device' ? 'Perangkat' : 'Aplikasi' }}<span v-if="item.device"> · {{ item.device }}</span></p>
                            <p v-if="item.message" class="mt-1 text-[8px] text-[#89859d]">{{ item.message }}</p>
                        </div>
                        <span :class="['shrink-0 rounded-md px-2 py-1 text-[8px] font-medium', statusTone(item.status)]">{{ statusLabel(item.status) }}</span>
                    </article>
                    <div v-if="history.data.length === 0" class="flex flex-col items-center py-8 text-center">
                        <span class="flex size-10 items-center justify-center rounded-full bg-[#f3efff] text-[#7958d7]"><Icon name="history" size="18" /></span>
                        <p class="mt-3 text-[10px] font-semibold text-[#514d66]">Belum ada riwayat pengingat.</p>
                        <p class="mt-1 text-[9px] text-[#89859d]">Riwayat akan muncul setelah jadwal dibuat atau diproses.</p>
                    </div>
                </div>
                <div class="mt-2 flex items-center justify-between border-t border-[#efedf5] pt-2 text-[9px] text-[#89859d]">
                    <span>Menampilkan {{ history.from || 0 }}–{{ history.to || 0 }} dari {{ history.total }} aktivitas.</span>
                    <div class="flex gap-2">
                        <Link v-if="history.prev_page_url" :href="history.prev_page_url" preserve-scroll class="font-medium text-[#7253d3]">Sebelumnya</Link>
                        <Link v-if="history.next_page_url" :href="history.next_page_url" preserve-scroll class="font-medium text-[#7253d3]">Berikutnya</Link>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>
