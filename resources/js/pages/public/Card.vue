<script setup>
import CardFace from '@/components/account/CardFace.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';

const props = defineProps({
    slug: { type: String, required: true },
    card: { type: Object, required: true },
    enquiry: { type: String, required: true },
});
// Sent in the background, also when the link opens another app.
const note = (key) => navigator.sendBeacon(route('public.card.event', props.slug), new URLSearchParams({ key }));
</script>

<template>
    <PublicLayout width="440px" plain>
        <CardFace :card="card" :contact="route('public.card.contact', slug)" @link="note" />
        <a :href="enquiry" class="btn btn-cta btn-lg mt-4 w-full"><Icon name="map-pin" :size="19" />Plan a trip with us</a>
    </PublicLayout>
</template>
