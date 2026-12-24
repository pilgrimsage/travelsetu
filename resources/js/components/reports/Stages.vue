<script setup>
import { Link } from '@inertiajs/vue3';
import { number } from '@/lib/format';
import { behind } from '@/lib/reports';

/** The sales funnel as eight steps. A lead can stand in more than one. */
defineProps({ steps: { type: Array, required: true }, report: { type: Object, required: true } });
</script>

<template>
    <ol class="grid grid-cols-2 gap-1.5 sm:grid-cols-4 lg:flex lg:gap-1">
        <li v-for="(step, i) in steps" :key="step.key" class="min-w-0 lg:flex-1">
            <Link
                :href="behind(report, { stage: step.key })"
                class="stage flex h-full min-h-[68px] flex-col items-center justify-center rounded-xl px-2 py-2.5 text-center transition hover:brightness-95 lg:rounded-none"
                :class="[step.key === 'lost' ? 'bg-red-bg text-red' : '', i === 0 && 'first']"
                :style="step.key === 'lost' ? null : { background: `color-mix(in srgb, var(--g500) ${26 - i * 3}%, var(--card))` }"
            >
                <span class="text-[11.5px] leading-tight">{{ step.label }}</span>
                <b class="num mt-0.5 text-[19px] leading-tight font-semibold">{{ number(step.count) }}</b>
            </Link>
        </li>
    </ol>
</template>

<style scoped>
@media (min-width: 1024px) {
    .stage {
        clip-path: polygon(0 0, calc(100% - 12px) 0, 100% 50%, calc(100% - 12px) 100%, 0 100%, 12px 50%);
        padding-left: 16px;
    }
    .stage.first {
        clip-path: polygon(0 0, calc(100% - 12px) 0, 100% 50%, calc(100% - 12px) 100%, 0 100%);
        padding-left: 8px;
    }
}
</style>
