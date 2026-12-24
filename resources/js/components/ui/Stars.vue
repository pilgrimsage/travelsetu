<script setup>
defineProps({ value: { type: Number, default: 0 }, size: { type: Number, default: 16 } });
</script>

<template>
    <span class="inline-flex gap-0.5" role="img" :aria-label="`${value} of 5 stars`"
        ><svg
            v-for="n in 5"
            :key="n"
            :width="size"
            :height="size"
            viewBox="0 0 24 24"
            :fill="n <= Math.round(value) ? '#eda100' : 'var(--line)'"
            aria-hidden="true"
        >
            <path d="M12 2.6l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.5l-5.9 3.1 1.2-6.5L2.5 9.5l6.6-.9z" /></svg
    ></span>
</template>
