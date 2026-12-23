<script setup>
import Icon from './Icon.vue';

defineProps({
    label: String,
    value: [String, Number],
    tone: { type: String, default: 'purple' },
    icon: { type: String, default: '' },
});

const tones = {
    purple: 'bg-[#f0eaff] text-[#7253d3]',
    blue: 'bg-[#edf2ff] text-[#5d7ccb]',
    orange: 'bg-[#fff1df] text-[#bd7128]',
    green: 'bg-[#e4f5ef] text-[#38866f]',
};
</script>

<template>
    <article class="flex min-h-[70px] items-center gap-3 rounded-xl border border-[#ebe9f2] bg-white px-3.5 py-3">
        <span v-if="icon" :class="['flex size-9 shrink-0 items-center justify-center rounded-[9px]', tones[tone] || tones.purple]"><Icon :name="icon" size="15" /></span>
        <div class="min-w-0">
            <p class="text-[10px] text-[#89859e]">{{ label }}</p>
            <p :class="['mt-0.5 text-[19px] font-semibold leading-5', icon ? 'text-[#302d45]' : (tones[tone] || tones.purple).split(' ').at(-1)]">{{ value }}</p>
        </div>
    </article>
</template>
