<script setup>
/** A QR code that our own server drew as SVG. The size is set by the class of the parent. */
defineProps({ svg: { type: String, default: '' }, label: { type: String, default: 'QR code' } });
</script>

<template>
    <!-- eslint-disable-next-line vue/no-v-html -- drawn by App\Support\Qr, never typed by anyone -->
    <div role="img" :aria-label="label" v-html="svg" />
</template>
