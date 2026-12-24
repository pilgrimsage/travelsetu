<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';

const props = defineProps({ status: { type: Number, required: true }, message: { type: String, default: '' } });
const words = {
    403: ['You can’t open this page', 'Your role does not include it. Ask the owner of your agency if you need it.'],
    404: ['We can’t find that page', 'The link may be old, or the page was removed. If someone sent it to you, ask them for a new one.'],
    419: ['The page waited too long', 'Please go back, refresh and try again.'],
    429: ['Too many tries', 'Please wait a minute and try again.'],
    503: ['Back in a moment', 'We are updating TravelSetu. Please try again in a few minutes.'],
};
const text = computed(() => words[props.status] ?? ['Something went wrong', 'The problem has been recorded. Please try again.']);
</script>

<template>
    <Head :title="text[0]" />
    <main class="flex min-h-dvh items-center justify-center p-6">
        <div class="max-w-md text-center">
            <p class="font-serif text-[64px] leading-none text-g500">{{ status }}</p>
            <h1 class="title mt-3">{{ text[0] }}</h1>
            <p class="sub mt-2">{{ message || text[1] }}</p>
            <Link v-if="$page.props.auth" href="/home" class="btn btn-cta mt-6">Go to my home page</Link>
        </div>
    </main>
</template>
