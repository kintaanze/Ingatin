<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import Brand from '../../Components/Brand.vue';
import Icon from '../../Components/Icon.vue';

const showPassword = ref(false);
const showPasswordConfirmation = ref(false);
const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

function register() {
    form.post('/register', {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
}
</script>

<template>
    <Head title="Buat akun" />
    <main class="flex min-h-screen items-center justify-center bg-[#f8f7fc] px-4 py-8">
        <section class="w-full max-w-[318px] rounded-xl border border-[#eeecf4] bg-white p-5 shadow-[0_2px_5px_rgba(39,31,69,0.03)]">
            <Brand />
            <h1 class="mt-4 text-[26px] font-bold leading-[1.12] tracking-[-0.045em] text-[#29263d]">Buat akun Ingatin</h1>
            <p class="mt-1.5 text-[11px] leading-[1.45] text-[#858198]">Daftar untuk mulai mengelola tugas dan jadwal akademikmu.</p>
            <form class="mt-4 space-y-3" @submit.prevent="register">
                <label class="block text-[10px] font-semibold text-[#3d394f]">Nama lengkap
                    <input v-model="form.name" required autocomplete="name" class="form-control mt-1 min-h-8" />
                    <span v-if="form.errors.name" class="mt-1 block text-[9px] font-normal text-[#be596e]" role="alert">{{ form.errors.name }}</span>
                </label>
                <label class="block text-[10px] font-semibold text-[#3d394f]">Email
                    <input v-model="form.email" required type="email" autocomplete="email" class="form-control mt-1 min-h-8" />
                    <span v-if="form.errors.email" class="mt-1 block text-[9px] font-normal text-[#be596e]" role="alert">{{ form.errors.email }}</span>
                </label>
                <label class="block text-[10px] font-semibold text-[#3d394f]">Kata sandi
                    <span class="relative mt-1 block">
                        <input v-model="form.password" required minlength="8" :type="showPassword ? 'text' : 'password'" autocomplete="new-password" class="form-control min-h-8 pr-9" />
                        <button type="button" class="absolute inset-y-0 right-0 flex w-9 items-center justify-center text-[#89859d] hover:text-[#7253d3]" :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" :aria-pressed="showPassword" @click="showPassword = !showPassword"><Icon :name="showPassword ? 'eyeOff' : 'eye'" size="15" /></button>
                    </span>
                    <span v-if="form.errors.password" class="mt-1 block text-[9px] font-normal text-[#be596e]" role="alert">{{ form.errors.password }}</span>
                </label>
                <label class="block text-[10px] font-semibold text-[#3d394f]">Konfirmasi kata sandi
                    <span class="relative mt-1 block">
                        <input v-model="form.password_confirmation" required minlength="8" :type="showPasswordConfirmation ? 'text' : 'password'" autocomplete="new-password" class="form-control min-h-8 pr-9" />
                        <button type="button" class="absolute inset-y-0 right-0 flex w-9 items-center justify-center text-[#89859d] hover:text-[#7253d3]" :aria-label="showPasswordConfirmation ? 'Sembunyikan konfirmasi kata sandi' : 'Tampilkan konfirmasi kata sandi'" :aria-pressed="showPasswordConfirmation" @click="showPasswordConfirmation = !showPasswordConfirmation"><Icon :name="showPasswordConfirmation ? 'eyeOff' : 'eye'" size="15" /></button>
                    </span>
                    <span v-if="form.errors.password_confirmation" class="mt-1 block text-[9px] font-normal text-[#be596e]" role="alert">{{ form.errors.password_confirmation }}</span>
                </label>
                <button class="button-primary min-h-8 w-full" :disabled="form.processing">{{ form.processing ? 'Memproses...' : 'Buat Akun' }}</button>
            </form>
            <p class="mt-4 text-center text-[10px] text-[#858198]">Sudah punya akun? <Link href="/login" class="font-semibold text-[#7253d3]">Masuk</Link></p>
        </section>
    </main>
</template>
