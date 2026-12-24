<script setup>
import { computed } from 'vue';
import icons from '@/lib/icons';

const props = defineProps({ name: { type: String, required: true }, size: { type: [Number, String], default: 18 } });
const shape = computed(() => icons[props.name] ?? icons['circle-dot']);
</script>

<template>
    <!-- eslint-disable vue/no-v-html -- the shapes come from lib/icons.js, never from data -->
    <svg
        :width="size"
        :height="size"
        viewBox="0 0 24 24"
        fill="none"
        stroke="currentColor"
        stroke-width="1.8"
        stroke-linecap="round"
        stroke-linejoin="round"
        aria-hidden="true"
        class="shrink-0"
        v-html="shape"
    />
</template>
