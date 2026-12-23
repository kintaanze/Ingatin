<script setup>
defineProps({ title: String, subtitle: String });
</script>

<template>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-[20px] font-semibold tracking-[-0.03em] text-[#302d45]">{{ title }}</h1>
            <p v-if="subtitle" class="mt-0.5 text-[10px] text-[#89859d]">{{ subtitle }}</p>
        </div>
        <slot />
    </div>
</template>
