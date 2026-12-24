<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({ title: { type: String, required: true }, sub: { type: String, default: '' }, back: { type: Object, default: null } });
</script>

<template>
    <Head :title="title" />
    <header class="mb-5 flex flex-wrap items-end justify-between gap-x-4 gap-y-3">
        <div class="min-w-0 flex-1 basis-80">
            <Link
                v-if="back"
                :href="back.href"
                class="mb-1.5 inline-flex items-center gap-1 text-[12.5px] font-medium text-ink3 hover:text-brand"
                ><Icon name="chevron-left" :size="14" />{{ back.label }}</Link
            >
            <h1 class="title">
                <slot name="title">{{ title }}</slot>
            </h1>
            <p v-if="sub || $slots.sub" class="sub mt-1">
                <slot name="sub">{{ sub }}</slot>
            </p>
        </div>
        <div v-if="$slots.default" class="flex max-w-full flex-wrap items-center gap-2"><slot /></div>
    </header>
</template>
