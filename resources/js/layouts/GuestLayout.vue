<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { watch } from 'vue';
import Toasts from '@/components/ui/Toasts.vue';
import { notice } from '@/lib/notice';

defineProps({ title: { type: String, required: true }, sub: { type: String, default: '' }, wide: Boolean });
const page = usePage();
watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) notice(flash.success);
        if (flash?.error) notice(flash.error, 'error');
    },
    { immediate: true },
);
</script>

<template>
    <main class="flex min-h-dvh items-center justify-center bg-linear-150 from-g600 via-g800 to-g900 p-4 sm:p-6">
        <div class="w-full" :class="wide ? 'max-w-[620px]' : 'max-w-[420px]'">
            <Link href="/" class="mb-5 flex items-center justify-center gap-3 text-white">
                <span class="flex size-10 items-center justify-center rounded-xl bg-white/15"><Icon name="logo" :size="22" /></span>
                <span class="font-serif text-[27px]">TravelSetu</span>
            </Link>
            <section class="rounded-3xl bg-card p-6 shadow-lg sm:p-8">
                <h1 class="title !text-[27px]">{{ title }}</h1>
                <p v-if="sub" class="sub mt-1">{{ sub }}</p>
                <div class="mt-5"><slot /></div>
            </section>
            <div class="mt-5 text-center text-[13px] text-g200"><slot name="foot" /></div>
        </div>
    </main>
    <Toasts />
</template>
