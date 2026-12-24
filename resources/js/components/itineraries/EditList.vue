<script setup>
import { nextTick, ref } from 'vue';
import EditText from './EditText.vue';

/** A list of lines. Enter adds one, Backspace on an empty one removes it. */
defineProps({
    label: { type: String, required: true },
    add: { type: String, default: 'Add a line' },
    placeholder: { type: String, default: 'Type here' },
});
const list = defineModel({ type: Array, required: true });
const box = ref(null);
const focus = (i) => nextTick(() => box.value?.querySelectorAll('[role=textbox]')[i]?.focus());

function insert(i) {
    list.value.splice(i, 0, '');
    focus(i);
}
function remove(i) {
    list.value.splice(i, 1);
    if (i > 0) focus(i - 1);
}
</script>

<template>
    <div>
        <ul ref="box" class="paper-list">
            <li v-for="(text, i) in list" :key="i" class="group/line relative pr-7">
                <EditText
                    v-model="list[i]"
                    tag="span"
                    class="block"
                    :label="`${label} ${i + 1}`"
                    :placeholder="placeholder"
                    @next="insert(i + 1)"
                    @empty="remove(i)"
                />
                <button
                    type="button"
                    class="absolute top-0 right-0 p-0.5 text-mut opacity-0 group-hover/line:opacity-100 hover:text-red focus-visible:opacity-100"
                    :aria-label="`Remove line ${i + 1}`"
                    @click="remove(i)"
                >
                    <Icon name="x" :size="14" />
                </button>
            </li>
        </ul>
        <button type="button" class="link mt-1.5 inline-flex items-center gap-1 text-[12px]" @click="insert(list.length)">
            <Icon name="plus" :size="13" />{{ add }}
        </button>
    </div>
</template>
