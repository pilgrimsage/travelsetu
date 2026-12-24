<script setup>
import { ref } from 'vue';

const props = defineProps({
    placeholder: { type: String, default: 'Type and press Enter' },
    id: { type: String, default: undefined },
    max: { type: Number, default: 12 },
});
const tags = defineModel({ type: Array, default: () => [] });
const text = ref('');

function add() {
    const value = text.value.trim().replace(/,$/, '');
    if (value && !tags.value.includes(value) && tags.value.length < props.max) tags.value = [...tags.value, value];
    text.value = '';
}
const remove = (tag) => (tags.value = tags.value.filter((t) => t !== tag));
</script>

<template>
    <div class="input flex h-auto flex-wrap items-center gap-1.5 !py-1.5">
        <span v-for="tag in tags" :key="tag" class="badge tone-green">
            {{ tag }}<button type="button" :aria-label="`Remove ${tag}`" @click="remove(tag)"><Icon name="x" :size="11" /></button>
        </span>
        <input
            :id="id"
            v-model="text"
            class="min-w-28 flex-1 bg-transparent py-0.5 outline-none"
            :placeholder="tags.length ? '' : placeholder"
            @keydown.enter.prevent="add"
            @keydown.,.prevent="add"
            @keydown.delete="!text && tags.length && remove(tags.at(-1))"
            @blur="add"
        />
    </div>
</template>
