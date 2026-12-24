<script setup>
defineProps({ tone: { type: String, default: 'gray' }, icon: { type: String, default: null } });
</script>

<template>
    <span class="badge" :class="`tone-${tone}`">
        <Icon v-if="icon" :name="icon" :size="12" />
        <slot />
    </span>
</template>
