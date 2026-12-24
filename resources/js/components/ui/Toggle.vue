<script setup>
defineProps({ label: { type: String, default: '' }, text: { type: String, default: '' }, disabled: Boolean, bare: Boolean });
const on = defineModel({ type: Boolean, default: false });
</script>

<template>
    <component :is="bare ? 'span' : 'label'" class="flex items-center gap-3" :class="disabled ? 'opacity-60' : 'cursor-pointer'">
        <span v-if="!bare" class="min-w-0 flex-1">
            <span class="block text-[13px] font-medium">{{ label }}</span>
            <span v-if="text" class="hint block">{{ text }}</span>
        </span>
        <button
            type="button"
            role="switch"
            :aria-checked="on"
            :aria-label="label"
            :disabled="disabled"
            class="relative h-6 w-[42px] shrink-0 rounded-full transition-colors"
            :class="on ? 'bg-g500' : 'bg-mut/45'"
            @click.stop="on = !on"
        >
            <span
                class="absolute top-[3px] left-[3px] size-[18px] rounded-full bg-white shadow transition-transform"
                :class="on && 'translate-x-[18px]'"
            />
        </button>
    </component>
</template>
