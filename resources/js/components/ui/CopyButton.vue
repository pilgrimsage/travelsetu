<script setup>
import { ref } from 'vue';
import { copy } from '@/lib/notice';

const props = defineProps({
    text: { type: String, required: true },
    label: { type: String, default: 'Copy' },
    message: { type: String, default: 'Copied.' },
});
const done = ref(false);

async function put() {
    if (!(await copy(props.text, props.message))) return;
    done.value = true;
    setTimeout(() => (done.value = false), 1600);
}
</script>

<template>
    <button type="button" @click="put">
        <Icon :name="done ? 'check' : 'copy'" :size="15" /><slot>{{ label }}</slot>
    </button>
</template>
