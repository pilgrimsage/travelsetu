<script setup>
defineProps({
    value: { type: Number, default: 0 },
    color: { type: String, default: 'var(--g500)' },
    height: { type: Number, default: 6 },
    label: { type: String, default: '' },
});
</script>

<template>
    <span
        class="block w-full overflow-hidden rounded-full bg-line"
        :style="{ height: `${height}px` }"
        role="progressbar"
        :aria-valuenow="Math.round(value)"
        aria-valuemin="0"
        aria-valuemax="100"
        :aria-label="label"
    >
        <span
            class="block h-full rounded-full transition-[width] duration-300"
            :style="{ width: `${Math.max(0, Math.min(100, value))}%`, background: color }"
        />
    </span>
</template>
