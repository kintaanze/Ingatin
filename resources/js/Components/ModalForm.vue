<script setup>
import { ref, watch } from 'vue';
import Icon from './Icon.vue';

const props = defineProps({
    open: Boolean,
    title: { type: String, default: 'Tambah data' },
    fields: { type: Array, default: () => [] },
    initial: { type: Object, default: () => ({}) },
    submitLabel: { type: String, default: 'Simpan' },
    errors: { type: Object, default: () => ({}) },
    processing: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'submit']);
const values = ref({});

watch(
    () => [props.open, props.initial],
    () => {
        values.value = Object.fromEntries(
            props.fields.map((field) => [field.name, props.initial[field.name] ?? '']),
        );
    },
    { immediate: true, deep: true },
);

function submit() {
    emit('submit', { ...values.value });
}
</script>

<template>
    <Teleport to="body">
        <div v-if="open" class="fixed inset-0 z-50 flex items-center justify-center bg-[#211b38]/35 p-4" @click.self="emit('close')">
            <section class="w-full max-w-[440px] rounded-2xl border border-[#ebe8f3] bg-white p-5 shadow-xl sm:p-6" role="dialog" aria-modal="true" :aria-label="title">
                <header class="mb-5 flex items-center justify-between">
                    <h2 class="text-[17px] font-semibold text-[#302d45]">{{ title }}</h2>
                    <button class="rounded-lg p-2 text-[#89859d] hover:bg-[#f5f2fc]" aria-label="Tutup dialog" @click="emit('close')"><Icon name="close" /></button>
                </header>
                <form class="space-y-4" @submit.prevent="submit">
                    <label v-for="field in fields" :key="field.name" class="block">
                        <span class="mb-1.5 block text-xs font-medium text-[#514d66]">{{ field.label }}</span>
                        <textarea v-if="field.type === 'textarea'" v-model="values[field.name]" :required="field.required !== false" :aria-invalid="Boolean(errors[field.name])" rows="3" class="form-control resize-y"></textarea>
                        <select v-else-if="field.type === 'select'" v-model="values[field.name]" :required="field.required !== false" :aria-invalid="Boolean(errors[field.name])" class="form-control">
                            <option v-if="!field.options.some((option) => option.value === '')" value="" disabled>Pilih {{ field.label.toLowerCase() }}</option>
                            <option v-for="option in field.options" :key="option.value" :value="option.value">{{ option.label }}</option>
                        </select>
                        <input v-else v-model="values[field.name]" :type="field.type || 'text'" :required="field.required !== false" :aria-invalid="Boolean(errors[field.name])" class="form-control" />
                        <span v-if="errors[field.name]" class="mt-1 block text-[10px] text-[#be596e]" role="alert">{{ errors[field.name] }}</span>
                    </label>
                    <footer class="flex justify-end gap-2 pt-2">
                        <button type="button" class="button-secondary" @click="emit('close')">Batal</button>
                        <button class="button-primary" :disabled="processing">{{ processing ? 'Menyimpan...' : submitLabel }}</button>
                    </footer>
                </form>
            </section>
        </div>
    </Teleport>
</template>
