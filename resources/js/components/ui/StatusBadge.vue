<script setup>
import { computed } from 'vue';
import * as words from '@/lib/words';

const props = defineProps({ set: { type: String, default: 'leadStatus' }, value: { type: String, default: '' } });
const info = computed(() => words[props.set]?.[props.value] ?? { label: props.value, tone: 'gray' });
</script>

<template>
    <span class="badge" :class="`tone-${info.tone}`">{{ info.label }}</span>
</template>
