<script setup>
import { Link } from '@inertiajs/vue3';
import { can, CHECK } from '@/lib/access';

/** Says that a paid feature is missing. What is already saved stays readable below it. */
defineProps({ title: { type: String, required: true }, text: { type: String, default: '' } });
</script>

<template>
    <section class="card mb-4 flex flex-wrap items-center gap-x-4 gap-y-3 !py-4">
        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-g50 text-brand"><Icon name="lock" :size="18" /></span>
        <div class="min-w-0 flex-1 basis-60">
            <h2 class="h3">{{ title }}</h2>
            <p v-if="text" class="sub mt-0.5">{{ text }}</p>
        </div>
        <Link v-if="can('settings', CHECK)" :href="route('billing.show')" class="btn btn-solid">See the plans</Link>
        <p v-else class="hint">Ask the owner to change the plan.</p>
    </section>
</template>
