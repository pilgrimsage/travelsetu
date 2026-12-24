<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { number } from '@/lib/format';

/** Steps people pass through. The second number is the share of the step before. */
const props = defineProps({ steps: { type: Array, required: true } });
const first = computed(() => Math.max(1, props.steps[0]?.value ?? 1));
const share = (i) => (i === 0 || !props.steps[i - 1].value ? null : Math.round((props.steps[i].value / props.steps[i - 1].value) * 100));
</script>

<template>
    <ol class="flex flex-col gap-2.5">
        <li v-for="(step, i) in steps" :key="step.label">
            <component :is="step.href ? Link : 'div'" :href="step.href || undefined" class="block" :class="step.href && 'hover:opacity-85'">
                <span class="mb-1 flex items-baseline justify-between text-[13px]">
                    <span>{{ step.label }}</span>
                    <span
                        ><b class="num font-semibold">{{ number(step.value) }}</b
                        ><span v-if="share(i) !== null" class="hint ml-2">{{ share(i) }}% of the step before</span></span
                    >
                </span>
                <span class="block h-5 overflow-hidden rounded-r-[4px] bg-soft"
                    ><span
                        class="block h-full rounded-r-[4px]"
                        :style="{
                            width: `${Math.max(step.value ? 1 : 0, (step.value / first) * 100)}%`,
                            background: 'var(--s3)',
                            opacity: 1 - i * 0.12,
                        }"
                /></span>
            </component>
        </li>
    </ol>
</template>
