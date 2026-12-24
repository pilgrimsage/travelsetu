<script setup>
import { computed } from 'vue';

/** What travellers see: the ad with a photo, and the one in Google search. */
const props = defineProps({
    creative: { type: Object, required: true },
    channels: { type: Array, default: () => ['facebook'] },
    photo: { type: String, default: null },
});
const isSearch = computed(() => props.channels.includes('google'));
const isPicture = computed(() => props.channels.some((key) => key !== 'google') || !props.channels.length);
const lines = (list) => (list ?? []).filter(Boolean);
const chat = computed(() => ['whatsapp', 'messenger'].includes(props.creative.tap));
</script>

<template>
    <section class="card">
        <h2 class="h3 mb-3">How it looks</h2>
        <div v-if="isPicture" class="overflow-hidden rounded-2xl ring-1 ring-line">
            <div class="flex h-36 items-center justify-center bg-gradient-to-br from-g400 to-g700 text-white">
                <img v-if="photo" :src="photo" alt="" class="size-full object-cover" /><Icon v-else name="mountain" :size="38" />
            </div>
            <div class="p-3.5">
                <p class="text-[13.5px] font-semibold">{{ creative.headline || 'Your headline' }}</p>
                <p class="mt-1 text-[12.5px] whitespace-pre-line text-ink2">
                    {{ creative.text || 'What the traveller reads under the photo.' }}
                </p>
                <span class="btn btn-cta btn-sm pointer-events-none mt-3">{{ chat ? 'Send message' : creative.cta || 'Get a quote' }}</span>
            </div>
        </div>
        <p v-if="isPicture && chat && creative.first_message" class="hint mt-3">They start the chat with: “{{ creative.first_message }}”</p>
        <div v-if="isSearch" class="rounded-2xl p-3.5 ring-1 ring-line" :class="isPicture && 'mt-3'">
            <p class="hint">In Google search</p>
            <p class="mt-1 text-[15px] leading-snug text-blue">
                {{ lines(creative.headlines).slice(0, 3).join(' | ') || 'Your headlines' }}
            </p>
            <p class="mt-1 text-[12.5px] text-ink2">{{ lines(creative.texts).slice(0, 2).join(' ') || 'Your lines of text.' }}</p>
        </div>
        <p v-if="isSearch" class="hint mt-2">Google mixes your headlines and lines, and keeps what works best.</p>
    </section>
</template>
