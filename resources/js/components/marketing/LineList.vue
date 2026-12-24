<script setup>
/** Short lines of an ad, each with its own limit. An empty one is always ready at the end. */
const props = defineProps({
    label: { type: String, required: true },
    longest: { type: Number, required: true },
    least: { type: Number, default: 1 },
    most: { type: Number, default: 15 },
});
const lines = defineModel({ type: Array, default: () => [] });
const set = (i, text) => {
    const next = [...lines.value];
    next[i] = text;
    lines.value = next;
};
const remove = (i) => (lines.value = lines.value.filter((_, index) => index !== i));
const shown = () => Math.min(props.most, Math.max(props.least, lines.value.length));
</script>

<template>
    <ul class="flex flex-col gap-1.5">
        <li v-for="i in shown()" :key="i" class="relative">
            <input
                :value="lines[i - 1] ?? ''"
                class="input !pr-20"
                :maxlength="longest"
                :aria-label="`${label} ${i}`"
                @input="set(i - 1, $event.target.value)"
            /><span class="hint absolute inset-y-0 right-3 flex items-center gap-2"
                >{{ longest - (lines[i - 1] ?? '').length
                }}<button
                    v-if="lines.length > least"
                    type="button"
                    :aria-label="`Remove ${label.toLowerCase()} ${i}`"
                    @click="remove(i - 1)"
                >
                    <Icon name="x" :size="13" /></button
            ></span>
        </li>
        <li v-if="shown() < most">
            <button
                type="button"
                class="link text-[12.5px]"
                @click="lines = [...Array.from({ length: shown() }, (_, i) => lines[i] ?? ''), '']"
            >
                Add another
            </button>
        </li>
    </ul>
</template>
