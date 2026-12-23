<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import Brand from '../../Components/Brand.vue';
import Icon from '../../Components/Icon.vue';

const showPassword = ref(false);
const form = useForm({
    email: '',
    password: '',
});

function submit() {
    form.post('/login', {
        onFinish: () => form.reset('password'),
    });
}
</script>

<template>
    <Head title="Masuk" />
    <main class="flex min-h-screen items-center justify-center bg-[#f8f7fc] px-4 py-8">
        <section class="w-full max-w-[318px] rounded-xl border border-[#eeecf4] bg-white p-5 shadow-[0_2px_5px_rgba(39,31,69,0.03)]">
            <Brand />
            <h1 class="mt-4 text-[26px] font-bold leading-[1.12] tracking-[-0.045em] text-[#29263d]">Masuk ke Ingatin</h1>
            <p class="mt-1.5 text-[11px] leading-[1.45] text-[#858198]">Masuk dengan akun terdaftar.</p>
            <form class="mt-4 space-y-3" @submit.prevent="submit">
                <label class="block text-[10px] font-semibold text-[#3d394f]">Email
                    <input v-model="form.email" required type="email" autocomplete="username" class="form-control mt-1 min-h-8" />
                    <span v-if="form.errors.email" class="mt-1 block text-[9px] font-normal text-[#be596e]" role="alert">{{ form.errors.email }}</span>
                </label>
                <label class="block text-[10px] font-semibold text-[#3d394f]">Kata sandi
                    <span class="relative mt-1 block">
                        <input v-model="form.password" required :type="showPassword ? 'text' : 'password'" autocomplete="current-password" class="form-control min-h-8 pr-9" />
                        <button type="button" class="absolute inset-y-0 right-0 flex w-9 items-center justify-center text-[#89859d] hover:text-[#7253d3]" :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" :aria-pressed="showPassword" @click="showPassword = !showPassword"><Icon :name="showPassword ? 'eyeOff' : 'eye'" size="15" /></button>
                    </span>
                    <span v-if="form.errors.password" class="mt-1 block text-[9px] font-normal text-[#be596e]" role="alert">{{ form.errors.password }}</span>
                </label>
                <button class="button-primary min-h-8 w-full" :disabled="form.processing">{{ form.processing ? 'Memproses...' : 'Masuk' }}</button>
            </form>
            <p class="mt-4 text-center text-[10px] text-[#858198]">Belum punya akun? <Link href="/register" class="font-semibold text-[#7253d3]">Daftar sekarang</Link></p>
        </section>
    </main>
</template>
