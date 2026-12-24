<script setup>
import { ref } from 'vue';
import { notice } from '@/lib/notice';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    accept: { type: String, default: 'image/*,.pdf' },
    multiple: Boolean,
    maxMb: { type: Number, default: 10 },
    disabled: Boolean,
});
const emit = defineEmits(['pick']);
const input = ref(null);

function pick(event) {
    const files = [...event.target.files];
    event.target.value = '';
    const tooBig = files.find((file) => file.size > props.maxMb * 1048576);
    if (tooBig) return notice(`${tooBig.name} is larger than ${props.maxMb} MB.`, 'error');
    if (files.length) emit('pick', props.multiple ? files : files[0]);
}
</script>

<template>
    <button type="button" v-bind="$attrs" :disabled="disabled" @click="input.click()">
        <slot><Icon name="upload" :size="15" />Upload</slot>
    </button>
    <input ref="input" type="file" class="hidden" :accept="accept" :multiple="multiple" @change="pick" />
</template>
