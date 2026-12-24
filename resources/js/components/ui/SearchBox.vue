<script setup>
import { ref, watch } from 'vue';

const props = defineProps({
    placeholder: { type: String, default: 'Search' },
    wait: { type: Number, default: 300 },
    value: { type: String, default: '' },
});
const emit = defineEmits(['search']);
const text = ref(props.value ?? '');
let timer = null;

watch(text, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => emit('search', value.trim()), props.wait);
});
</script>

<template>
    <label class="relative block">
        <Icon name="search" :size="16" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-mut" />
        <input v-model="text" type="search" class="input input-sm !pl-9" :placeholder="placeholder" :aria-label="placeholder" />
    </label>
</template>
