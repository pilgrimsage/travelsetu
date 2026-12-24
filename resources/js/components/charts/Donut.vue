<script setup>
import { computed, ref } from 'vue';
import { foldSmall } from '@/lib/chart';
import { number } from '@/lib/format';

const props = defineProps({
    /** [{label, value, color}] */
    items: { type: Array, required: true },
    word: { type: String, default: 'total' },
    size: { type: Number, default: 148 },
    format: { type: Function, default: number },
    keep: { type: Number, default: 5 },
});
const active = ref(null);
const parts = computed(() => foldSmall(props.items, props.keep));
const total = computed(() => parts.value.reduce((sum, part) => sum + part.value, 0));
const radius = 42;
const around = 2 * Math.PI * radius;
const arcs = computed(() => {
    let start = 0;

    return parts.value.map((part) => {
        const length = (part.value / total.value) * around;
        const arc = {
            ...part,
            share: Math.round((part.value / total.value) * 100),
            length: Math.max(1, length - (parts.value.length > 1 ? 1.6 : 0)),
            offset: -start,
        };
        start += length;

        return arc;
    });
});
</script>

<template>
    <div v-if="total" class="flex flex-wrap items-center gap-x-6 gap-y-4">
        <div class="relative mx-auto shrink-0 sm:mx-0" :style="{ width: `${size}px`, height: `${size}px` }">
            <svg
                viewBox="0 0 100 100"
                class="size-full -rotate-90"
                role="img"
                :aria-label="parts.map((p) => `${p.label} ${format(p.value)}`).join(', ')"
            >
                <circle
                    v-for="arc in arcs"
                    :key="arc.label"
                    cx="50"
                    cy="50"
                    :r="radius"
                    fill="none"
                    :stroke="arc.color ?? 'var(--s0)'"
                    :stroke-width="active === arc.label ? 14 : 12"
                    :stroke-dasharray="`${arc.length} ${around - arc.length}`"
                    :stroke-dashoffset="arc.offset"
                    class="transition-[stroke-width,opacity]"
                    :opacity="active && active !== arc.label ? 0.35 : 1"
                    @pointerenter="active = arc.label"
                    @pointerleave="active = null"
                />
            </svg>
            <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center">
                <span class="text-[22px] leading-none font-semibold">{{
                    format(active ? arcs.find((a) => a.label === active).value : total)
                }}</span>
                <span class="hint mt-1">{{ active ?? word }}</span>
            </div>
        </div>
        <ul class="min-w-[170px] flex-1">
            <li
                v-for="arc in arcs"
                :key="arc.label"
                tabindex="0"
                class="flex items-center gap-2.5 rounded-lg px-2 py-1.5 text-[13px]"
                :class="active === arc.label && 'bg-soft'"
                @pointerenter="active = arc.label"
                @pointerleave="active = null"
                @focus="active = arc.label"
                @blur="active = null"
            >
                <span class="size-2.5 shrink-0 rounded-[3px]" :style="{ background: arc.color ?? 'var(--s0)' }" />
                <span class="clamp-1 flex-1">{{ arc.label }}</span>
                <span class="num font-semibold">{{ format(arc.value) }}</span>
                <span class="num w-9 text-right text-mut">{{ arc.share }}%</span>
            </li>
        </ul>
    </div>
    <p v-else class="hint py-8 text-center">Nothing to show for this period yet.</p>
</template>
