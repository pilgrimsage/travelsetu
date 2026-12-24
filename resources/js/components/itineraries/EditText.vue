<script setup>
import { nextTick, onMounted, ref, watch } from 'vue';

/** A piece of text on the paper that can be typed into. Plain text only. */
defineProps({
    tag: { type: String, default: 'span' },
    label: { type: String, required: true },
    placeholder: { type: String, default: 'Type here' },
});
const model = defineModel({ type: String, default: '' });
const emit = defineEmits(['next', 'empty']);
const el = ref(null);
const put = () => el.value && el.value.textContent !== (model.value ?? '') && (el.value.textContent = model.value ?? '');
onMounted(put);
watch(model, put);
const read = () => (model.value = el.value.innerText.replace(/\s*\n\s*/g, ' '));

function onKey(event) {
    if (event.key === 'Enter') {
        event.preventDefault();
        emit('next');
    }
    if (event.key === 'Backspace' && !el.value.textContent) {
        event.preventDefault();
        emit('empty');
    }
}
defineExpose({ focus: () => nextTick(() => el.value?.focus()) });
</script>

<template>
    <component
        :is="tag"
        ref="el"
        class="edit-text"
        contenteditable="plaintext-only"
        role="textbox"
        :aria-label="label"
        :data-placeholder="placeholder"
        spellcheck="true"
        @input="read"
        @keydown="onKey"
    />
</template>
