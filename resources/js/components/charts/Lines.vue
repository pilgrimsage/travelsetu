<script setup>
import { computed, ref } from 'vue';
import { ticks, useWidth } from '@/lib/chart';
import { number } from '@/lib/format';

const props = defineProps({
    /** [{label, note?, values: {key: number}}] */
    rows: { type: Array, required: true },
    series: { type: Array, required: true },
    height: { type: Number, default: 200 },
    format: { type: Function, default: number },
    axis: { type: Function, default: null },
});
const { box, width } = useWidth();
const active = ref(null);
const steps = computed(() => ticks(Math.max(0, ...props.rows.flatMap((row) => props.series.map((s) => row.values[s.key] ?? 0)))));
const tick = (step) => (props.axis ?? props.format)(step);
// Room for the longest number on the left.
const left = computed(() => 12 + Math.max(...steps.value.map((step) => tick(step).length)) * 6.6);
const x = (i) => left.value + (props.rows.length < 2 ? 0 : (i / (props.rows.length - 1)) * (width.value - left.value - 10));
const y = (value) => 8 + (1 - value / steps.value.at(-1)) * (props.height - 32);
const path = (key) => props.rows.map((row, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)},${y(row.values[key] ?? 0).toFixed(1)}`).join('');
const every = computed(() => Math.max(1, Math.ceil(props.rows.length / Math.max(2, Math.floor((width.value - left.value) / 62)))));

function onMove(event) {
    const at = event.currentTarget.getBoundingClientRect();
    const i = Math.round(((event.clientX - at.left - left.value) / (width.value - left.value - 10)) * (props.rows.length - 1));
    active.value = Math.max(0, Math.min(props.rows.length - 1, i));
}
function onKey(event) {
    if (event.key === 'ArrowRight') active.value = Math.min(props.rows.length - 1, (active.value ?? -1) + 1);
    if (event.key === 'ArrowLeft') active.value = Math.max(0, (active.value ?? props.rows.length) - 1);
}
</script>

<template>
    <div>
        <ul v-if="series.length > 1" class="mb-3 flex flex-wrap gap-x-4 gap-y-1">
            <li v-for="s in series" :key="s.key" class="flex items-center gap-1.5 text-[12px] text-ink2">
                <span class="h-0.5 w-4 rounded" :style="{ background: s.color }" />{{ s.label }}
            </li>
        </ul>
        <div
            ref="box"
            class="relative"
            tabindex="0"
            role="img"
            aria-label="Line chart. Use the arrow keys to read each point."
            @pointermove="onMove"
            @pointerleave="active = null"
            @blur="active = null"
            @keydown="onKey"
        >
            <svg :width="width" :height="height" class="block">
                <g v-for="step in steps" :key="step">
                    <line :x1="left" :x2="width" :y1="y(step)" :y2="y(step)" stroke="var(--grid)" />
                    <text :x="left - 7" :y="y(step) + 4" text-anchor="end" font-size="11" fill="var(--mut)">{{ tick(step) }}</text>
                </g>
                <template v-for="(row, i) in rows" :key="row.label">
                    <text
                        v-if="i % every === 0"
                        :x="x(i)"
                        :y="height - 4"
                        :text-anchor="i === 0 ? 'start' : i > rows.length - 2 ? 'end' : 'middle'"
                        font-size="11"
                        fill="var(--mut)"
                    >
                        {{ row.label }}
                    </text>
                </template>
                <line
                    v-if="active !== null"
                    :x1="x(active)"
                    :x2="x(active)"
                    :y1="4"
                    :y2="height - 24"
                    stroke="var(--mut)"
                    stroke-dasharray="3 3"
                />
                <path
                    v-for="s in series"
                    :key="s.key"
                    :d="path(s.key)"
                    fill="none"
                    :stroke="s.color"
                    stroke-width="2"
                    stroke-linejoin="round"
                    stroke-linecap="round"
                />
                <template v-if="active !== null">
                    <circle
                        v-for="s in series"
                        :key="s.key"
                        :cx="x(active)"
                        :cy="y(rows[active].values[s.key] ?? 0)"
                        r="4.5"
                        :fill="s.color"
                        stroke="var(--card)"
                        stroke-width="2"
                    />
                </template>
            </svg>
            <div
                v-if="active !== null"
                class="pointer-events-none absolute top-1 z-10 rounded-xl bg-g900 px-3 py-2 text-[12px] whitespace-nowrap text-white shadow-lg"
                :style="x(active) > width / 2 ? { right: `${width - x(active) + 12}px` } : { left: `${x(active) + 12}px` }"
            >
                <p class="mb-0.5 text-[11px] text-white/70">{{ rows[active].note ?? rows[active].label }}</p>
                <p v-for="s in series" :key="s.key" class="flex items-center gap-1.5">
                    <span class="size-2 rounded-[2px]" :style="{ background: s.color }" />{{ s.label }}
                    <b class="num ml-auto pl-3">{{ format(rows[active].values[s.key] ?? 0) }}</b>
                </p>
            </div>
        </div>
    </div>
</template>
