<script setup>
import { computed } from 'vue';
import { initials } from '@/lib/format';

const props = defineProps({
    name: { type: String, default: '' },
    photo: { type: String, default: null },
    size: { type: Number, default: 36 },
    round: { type: Boolean, default: true },
});

const pairs = [
    ['#1d9e75', '#0f5140'],
    ['#6d63c9', '#4a3fa3'],
    ['#c4567c', '#93325a'],
    ['#4c86cf', '#245fab'],
    ['#b97a24', '#7f4f0c'],
    ['#c95f45', '#93371f'],
];
// The same person always gets the same colour.
const pair = computed(() => pairs[[...props.name].reduce((sum, letter) => (sum * 31 + letter.charCodeAt(0)) >>> 0, 7) % pairs.length]);
</script>

<template>
    <span
        class="inline-flex shrink-0 items-center justify-center overflow-hidden font-semibold text-white"
        :style="{
            width: `${size}px`,
            height: `${size}px`,
            fontSize: `${Math.round(size * 0.35)}px`,
            borderRadius: round ? '999px' : `${Math.round(size * 0.3)}px`,
            background: `linear-gradient(150deg, ${pair[0]}, ${pair[1]})`,
        }"
    >
        <img v-if="photo" :src="photo" alt="" class="size-full object-cover" />
        <span v-else aria-hidden="true">{{ initials(name) }}</span>
    </span>
</template>
