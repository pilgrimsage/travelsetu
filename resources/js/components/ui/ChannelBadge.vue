<script setup>
import { computed } from 'vue';
import Badge from './Badge.vue';
import { channels } from '@/lib/words';

const props = defineProps({ channel: { type: String, required: true }, iconOnly: Boolean });
const info = computed(() => channels[props.channel] ?? { label: props.channel, icon: 'message', tone: 'gray' });
</script>

<template>
    <span
        v-if="iconOnly"
        class="inline-flex size-6 items-center justify-center rounded-lg"
        :class="`tone-${info.tone}`"
        :title="info.label"
    >
        <Icon :name="info.icon" :size="14" /><span class="sr-only">{{ info.label }}</span>
    </span>
    <Badge v-else :tone="info.tone" :icon="info.icon">{{ info.label }}</Badge>
</template>
