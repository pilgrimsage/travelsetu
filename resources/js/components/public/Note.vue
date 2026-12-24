<script setup>
/** One coloured line that says how things stand. */
defineProps({
    tone: { type: String, default: 'green' },
    icon: { type: String, default: 'info-circle' },
    title: { type: String, default: '' },
});
</script>

<template>
    <div class="flex items-start gap-3 rounded-2xl px-4 py-3.5" :class="`tone-${tone}`" role="status">
        <Icon :name="icon" :size="20" class="mt-px shrink-0" />
        <div class="min-w-0 flex-1">
            <b v-if="title" class="block">{{ title }}</b>
            <div class="text-ink2"><slot /></div>
        </div>
        <slot name="action" />
    </div>
</template>
