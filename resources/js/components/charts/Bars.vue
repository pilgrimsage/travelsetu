<script setup>
import { computed, ref } from 'vue';
import { ticks } from '@/lib/chart';
import { number } from '@/lib/format';

const props = defineProps({
    /** [{label, note?, values: {key: number}}] */
    rows: { type: Array, required: true },
    /** [{key, label, color}] */
    series: { type: Array, default: () => [{ key: 'value', label: 'Count', color: 'var(--s3)' }] },
    height: { type: Number, default: 180 },
    format: { type: Function, default: number },
    axis: { type: Function, default: null },
});
const active = ref(null);
const steps = computed(() => ticks(Math.max(0, ...props.rows.flatMap((row) => props.series.map((s) => row.values[s.key] ?? 0)))));
const top = computed(() => steps.value.at(-1));
// Every label when they fit, otherwise every second or third.
const every = computed(() => Math.ceil(props.rows.length / 12));
</script>

<template>
    <div>
        <ul v-if="series.length > 1" class="mb-3 flex flex-wrap gap-x-4 gap-y-1">
            <li v-for="s in series" :key="s.key" class="flex items-center gap-1.5 text-[12px] text-ink2">
                <span class="size-2.5 rounded-[3px]" :style="{ background: s.color }" />{{ s.label }}
            </li>
        </ul>
        <div class="flex gap-2">
            <div class="num relative shrink-0 text-right text-[11px] text-mut" :style="{ height: `${height}px` }">
                <span class="invisible">{{ (axis ?? format)(top) }}</span>
                <span
                    v-for="step in steps"
                    :key="step"
                    class="absolute right-0 -translate-y-1/2"
                    :style="{ top: `${(1 - step / top) * 100}%` }"
                    >{{ (axis ?? format)(step) }}</span
                >
            </div>
            <div class="min-w-0 flex-1">
                <div class="relative" :style="{ height: `${height}px` }">
                    <span
                        v-for="step in steps"
                        :key="step"
                        class="absolute inset-x-0 border-t"
                        :style="{ top: `${(1 - step / top) * 100}%`, borderColor: 'var(--grid)' }"
                    />
                    <div class="absolute inset-0 flex">
                        <div
                            v-for="(row, i) in rows"
                            :key="row.label"
                            tabindex="0"
                            role="img"
                            :aria-label="`${row.note ?? row.label}: ${series.map((s) => `${s.label} ${format(row.values[s.key] ?? 0)}`).join(', ')}`"
                            class="relative flex h-full min-w-0 flex-1 items-end justify-center gap-[2px] rounded-md px-[3px] outline-offset-0"
                            :class="active === i && 'bg-soft/80'"
                            @pointerenter="active = i"
                            @pointerleave="active = null"
                            @focus="active = i"
                            @blur="active = null"
                        >
                            <span
                                v-for="s in series"
                                :key="s.key"
                                class="max-w-[24px] flex-1 rounded-t-[4px]"
                                :style="{
                                    height: `${((row.values[s.key] ?? 0) / top) * 100}%`,
                                    minHeight: row.values[s.key] ? '2px' : 0,
                                    background: s.color,
                                }"
                            />
                            <div
                                v-if="active === i"
                                class="pointer-events-none absolute bottom-full z-10 mb-1 rounded-xl bg-g900 px-3 py-2 text-[12px] whitespace-nowrap text-white shadow-lg"
                                :class="
                                    i < rows.length / 3 ? 'left-0' : i > (rows.length * 2) / 3 ? 'right-0' : 'left-1/2 -translate-x-1/2'
                                "
                                :style="{ marginBottom: `-${Math.min(40, height / 4)}px` }"
                            >
                                <p class="mb-0.5 text-[11px] text-white/70">{{ row.note ?? row.label }}</p>
                                <p v-for="s in series" :key="s.key" class="flex items-center gap-1.5">
                                    <span class="size-2 rounded-[2px]" :style="{ background: s.color }" />{{ s.label }}
                                    <b class="num ml-auto pl-3">{{ format(row.values[s.key] ?? 0) }}</b>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="mt-1.5 flex text-[11px] text-mut">
                    <span v-for="(row, i) in rows" :key="row.label" class="clamp-1 min-w-0 flex-1 text-center">{{
                        i % every === 0 ? row.label : ''
                    }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
