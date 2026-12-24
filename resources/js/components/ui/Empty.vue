<script setup>
defineProps({
    icon: { type: String, default: 'inbox' },
    title: { type: String, required: true },
    text: { type: String, default: '' },
    small: Boolean,
});
</script>

<template>
    <div class="flex flex-col items-center text-center" :class="small ? 'px-4 py-6' : 'px-6 py-12'">
        <span class="mb-3 flex items-center justify-center rounded-2xl bg-g50 text-brand" :class="small ? 'size-10' : 'size-13'"
            ><Icon :name="icon" :size="small ? 19 : 24"
        /></span>
        <p class="font-semibold" :class="small ? 'text-[13px]' : 'text-[15px]'">{{ title }}</p>
        <p v-if="text" class="hint mt-1 max-w-sm">{{ text }}</p>
        <div v-if="$slots.default" class="mt-4 flex flex-wrap justify-center gap-2"><slot /></div>
    </div>
</template>
