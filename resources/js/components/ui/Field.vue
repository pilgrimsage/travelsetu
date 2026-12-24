<script setup>
import { useId } from 'vue';

defineProps({
    label: { type: String, default: '' },
    hint: { type: String, default: '' },
    error: { type: String, default: '' },
    optional: Boolean,
});
const id = useId();
</script>

<template>
    <div class="min-w-0">
        <label v-if="label" :for="id" class="label">{{ label }}<span v-if="optional" class="font-normal text-mut"> (optional)</span></label>
        <slot :id="id" :invalid="error ? 'true' : undefined" />
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <p v-else-if="hint" class="hint mt-1">{{ hint }}</p>
    </div>
</template>
