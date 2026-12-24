<script setup>
import { computed } from 'vue';

const props = defineProps({
    value: { type: Number, default: 0 },
    size: { type: Number, default: 40 },
    width: { type: Number, default: 4 },
    tone: { type: String, default: null },
    suffix: { type: String, default: '' },
    label: { type: String, default: '' },
});
const radius = computed(() => (props.size - props.width) / 2);
const around = computed(() => 2 * Math.PI * radius.value);
const color = computed(() => props.tone ?? (props.value >= 75 ? 'var(--g500)' : props.value >= 45 ? 'var(--s4)' : 'var(--s0)'));
</script>

<template>
    <span
        class="relative inline-flex shrink-0 items-center justify-center"
        :style="{ width: `${size}px`, height: `${size}px` }"
        role="img"
        :aria-label="`${label} ${value}${suffix}`.trim()"
    >
        <svg :width="size" :height="size" class="-rotate-90">
            <circle :cx="size / 2" :cy="size / 2" :r="radius" fill="none" stroke="var(--line)" :stroke-width="width" />
            <circle
                v-if="value > 0"
                :cx="size / 2"
                :cy="size / 2"
                :r="radius"
                fill="none"
                :stroke="color"
                :stroke-width="width"
                stroke-linecap="round"
                :stroke-dasharray="around"
                :stroke-dashoffset="around * (1 - Math.min(100, value) / 100)"
            />
        </svg>
        <span class="absolute font-semibold" :style="{ fontSize: `${Math.max(10, Math.round(size * 0.27))}px` }"
            ><slot>{{ value }}{{ suffix }}</slot></span
        >
    </span>
</template>
