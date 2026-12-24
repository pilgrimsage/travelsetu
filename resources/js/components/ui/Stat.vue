<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    label: { type: String, required: true },
    value: { type: [String, Number], default: '' },
    text: { type: String, default: '' },
    icon: { type: String, default: null },
    tone: { type: String, default: 'green' },
    href: { type: String, default: null },
    active: Boolean,
    textTone: { type: String, default: '' },
});
</script>

<template>
    <component
        :is="href ? Link : 'div'"
        :href="href ?? undefined"
        :preserve-scroll="href ? true : undefined"
        class="card card-sm flex items-start gap-3 text-left"
        :class="[href && 'transition hover:-translate-y-px', active && 'ring-2 ring-g500']"
        :aria-current="active ? 'true' : undefined"
    >
        <span class="min-w-0 flex-1">
            <span class="block text-[12.5px] font-medium text-ink3">{{ label }}</span>
            <span class="mt-1 block text-[24px] leading-tight font-semibold tracking-tight"
                ><slot name="value">{{ value }}</slot></span
            >
            <span v-if="text || $slots.default" class="hint mt-0.5 block" :class="textTone"
                ><slot>{{ text }}</slot></span
            >
        </span>
        <span v-if="icon" class="hidden size-9 shrink-0 items-center justify-center rounded-xl sm:flex" :class="`tone-${tone}`"
            ><Icon :name="icon"
        /></span>
    </component>
</template>
