<script setup>
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import Brand from '../Components/Brand.vue';
import Icon from '../Components/Icon.vue';

const page = usePage();
const sidebarOpen = ref(false);
const desktopSidebarVisible = ref(true);
const profileOpen = ref(false);
const notificationsOpen = ref(false);
const helpOpen = ref(false);
const currentUser = computed(() => page.props.auth?.user || null);
const userName = computed(() => currentUser.value?.name || 'Pengguna');
const userInitials = computed(() => currentUser.value?.name
    ? currentUser.value.name.split(/\s+/).slice(0, 2).map((part) => part[0]).join('').toUpperCase()
    : '?');
const currentPath = computed(() => page.url.split('?')[0]);
const currentTitle = computed(() => navigation.flatMap((group) => group.items).find((item) => item.href === currentPath.value)?.label || 'Dashboard');

const navigation = [
    { label: 'WORKSPACE', items: [
        { label: 'Dashboard', href: '/dashboard', icon: 'grid' },
        { label: 'Daftar Tugas', href: '/tasks', icon: 'tasks' },
        { label: 'Kalender Akademik', href: '/calendar', icon: 'calendar' },
        { label: 'Mata Kuliah', href: '/courses', icon: 'book' },
    ] },
    { label: 'INTEGRASI IOT', items: [
        { label: 'Perangkat Robot', href: '/devices', icon: 'bot' },
        { label: 'Pengaturan Pengingat', href: '/reminders', icon: 'bell' },
        { label: 'Riwayat Pengingat', href: '/reminders/history', icon: 'history' },
    ] },
];
</script>

<template>
    <div class="min-h-screen bg-[#f8f7fc] text-[#302d45]">
        <header class="fixed inset-x-0 top-0 z-30 flex h-[52px] items-center border-b border-[#f1eff6] bg-white">
            <Link href="/dashboard" :class="['flex h-full shrink-0 items-center overflow-hidden px-4 transition-[width] duration-300 max-md:w-auto', desktopSidebarVisible ? 'md:w-[156px]' : 'md:w-[56px]']"><Brand /></Link>
            <button class="mr-3 rounded-lg p-2 text-[#817c99] hover:bg-[#f4f1fb] md:hidden" aria-label="Buka navigasi" aria-controls="app-sidebar" :aria-expanded="sidebarOpen" @click="sidebarOpen = !sidebarOpen"><Icon :name="sidebarOpen ? 'close' : 'menu'" /></button>
            <button class="mr-3 hidden rounded-lg p-2 text-[#817c99] hover:bg-[#f4f1fb] md:flex" :aria-label="desktopSidebarVisible ? 'Sembunyikan navigasi' : 'Tampilkan navigasi'" aria-controls="app-sidebar" :aria-expanded="desktopSidebarVisible" @click="desktopSidebarVisible = !desktopSidebarVisible"><Icon name="menu" /></button>
            <div class="min-w-0 flex-1 truncate text-[11px] font-semibold text-[#302d45]">{{ currentTitle }}</div>
            <div class="relative flex items-center gap-3 px-4 sm:gap-4 sm:px-6">
                <button class="relative rounded-md p-1 text-[#817c99]" aria-label="Notifikasi" :aria-expanded="notificationsOpen" @click="notificationsOpen = !notificationsOpen"><Icon name="bell" size="16" /></button>
                <div v-if="notificationsOpen" class="absolute right-[100px] top-10 z-40 w-60 rounded-xl border border-[#ece9f3] bg-white p-3 shadow-lg">
                    <p class="text-[10px] font-semibold">Notifikasi</p>
                    <p class="mt-2 text-[9px] leading-4 text-[#89859d]">Notifikasi aplikasi belum diimplementasikan. Aktivitas pengingat yang tercatat dapat dilihat di riwayat.</p>
                    <Link href="/reminders/history" class="mt-2 block text-[9px] font-semibold text-[#7253d3]">Riwayat pengingat →</Link>
                </div>
                <button class="flex items-center gap-2 text-left" @click="profileOpen = !profileOpen">
                    <span class="flex size-[26px] items-center justify-center rounded-full bg-[#eee8ff] text-[9px] font-semibold text-[#7253d3]">{{ userInitials }}</span>
                    <span class="hidden sm:block"><span class="block text-[10px] font-semibold leading-3">{{ userName }}</span><span class="block text-[9px] text-[#89859d]">{{ currentUser?.email || 'Akun' }}⌄</span></span>
                </button>
                <div v-if="profileOpen" class="absolute right-4 top-10 z-40 w-40 rounded-xl border border-[#ece9f3] bg-white p-2 text-xs shadow-lg">
                    <Link v-if="currentUser" href="/logout" method="post" as="button" class="block w-full rounded-lg px-3 py-2 text-left hover:bg-[#f7f5fc]">Keluar</Link>
                    <template v-else>
                        <Link href="/login" class="block rounded-lg px-3 py-2 hover:bg-[#f7f5fc]">Masuk</Link>
                        <Link href="/register" class="block rounded-lg px-3 py-2 hover:bg-[#f7f5fc]">Daftar akun</Link>
                    </template>
                </div>
            </div>
        </header>

        <aside id="app-sidebar" :class="['fixed bottom-0 left-0 top-[52px] z-20 w-[156px] border-r border-[#f1eff6] bg-white px-3 pb-4 pt-2 transition-transform duration-300 ease-in-out', sidebarOpen ? 'translate-x-0 shadow-xl' : '-translate-x-full', desktopSidebarVisible ? 'md:translate-x-0' : 'md:-translate-x-full']">
            <div v-for="group in navigation" :key="group.label" class="mb-3">
                <p class="mb-1.5 px-1 text-[8px] font-bold tracking-[0.18em] text-[#8d89a1]">{{ group.label }}</p>
                <Link v-for="item in group.items" :key="item.href" :href="item.href" :class="['mb-1 flex min-h-8 items-center gap-2 rounded-md px-2 text-[10px] transition-colors', currentPath === item.href ? 'bg-[#eee8ff] font-semibold text-[#7253d3]' : 'text-[#77738d] hover:bg-[#f7f5fc]']" @click="sidebarOpen = false">
                    <Icon :name="item.icon" size="14" /><span class="whitespace-nowrap">{{ item.label }}</span>
                </Link>
            </div>
            <div class="absolute bottom-4 left-3 right-3">
                <div v-if="helpOpen" class="absolute bottom-12 left-0 z-30 w-56 rounded-xl border border-[#ece9f3] bg-white p-3 shadow-lg" role="dialog" aria-label="Pusat bantuan">
                    <p class="text-[10px] font-semibold">Pusat bantuan</p>
                    <p class="mt-1 text-[9px] leading-4 text-[#89859d]">Gunakan menu berikut untuk mengelola data Ingatin.</p>
                    <Link href="/tasks" class="mt-2 block text-[9px] font-semibold text-[#7253d3]" @click="helpOpen = false">Kelola tugas →</Link>
                    <Link href="/reminders" class="mt-1 block text-[9px] font-semibold text-[#7253d3]" @click="helpOpen = false">Atur pengingat →</Link>
                </div>
                <button class="mb-2 flex items-center gap-2 px-1 py-1 text-[10px] text-[#85819b]" :aria-expanded="helpOpen" @click="helpOpen = !helpOpen"><Icon name="help" size="13" />Bantuan</button>
                <div class="flex items-center gap-1.5 rounded-md bg-[#eee8ff] px-2 py-2 text-[9px] text-[#7253d3]"><span class="size-1.5 rounded-full bg-[#7253d3]"></span>Data akun tersimpan</div>
            </div>
        </aside>
        <button v-if="sidebarOpen" class="fixed inset-0 z-10 bg-[#211b38]/25 md:hidden" aria-label="Tutup navigasi" @click="sidebarOpen = false"></button>

        <main :class="['min-h-screen pt-[52px] transition-[margin] duration-300 ease-in-out', desktopSidebarVisible ? 'md:ml-[156px]' : 'md:ml-0']">
            <div class="mx-auto w-full max-w-[1360px] px-4 py-5 sm:px-5 lg:px-6">
                <p v-if="page.props.flash?.success" class="mb-3 rounded-lg bg-[#e4f5ef] px-3 py-2 text-[10px] text-[#38866f]" role="status">{{ page.props.flash.success }}</p>
                <p v-if="page.props.flash?.error" class="mb-3 rounded-lg bg-[#ffedf0] px-3 py-2 text-[10px] text-[#be596e]" role="alert">{{ page.props.flash.error }}</p>
                <slot />
            </div>
        </main>
    </div>
</template>
