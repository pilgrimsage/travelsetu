<script setup>
/** Pick from the agency's own groups of travellers. */
defineProps({ groups: { type: Array, required: true } });
const picked = defineModel({ type: Array, default: () => [] });
const flip = (key) => (picked.value = picked.value.includes(key) ? picked.value.filter((k) => k !== key) : [...picked.value, key]);
</script>

<template>
    <div class="flex flex-wrap gap-1.5">
        <button
            v-for="group in groups"
            :key="group.key"
            type="button"
            class="chip"
            :class="{ on: picked.includes(group.key) }"
            :aria-pressed="picked.includes(group.key)"
            :title="group.why"
            @click="flip(group.key)"
        >
            <Icon :name="group.icon" :size="14" />{{ group.name }}<span class="num text-ink3">{{ group.count }}</span>
        </button>
    </div>
</template>
