<script setup>
import { ref, watch } from 'vue';
import { setQuery } from '@/lib/query';

/** Period picker. It keeps the choice in the address, so a page can be shared. */
const props = defineProps({
    range: { type: Object, required: true },
    options: { type: Object, default: () => ({ all: 'All time', last_30: '30 days', last_90: '90 days', year: 'Year' }) },
    only: { type: Array, default: undefined },
});
const from = ref(props.range.key === 'custom' ? props.range.from : null);
const to = ref(props.range.key === 'custom' ? props.range.to : null);
const custom = ref(props.range.key === 'custom');
watch(
    () => props.range.key,
    (key) => (custom.value = key === 'custom'),
);

const go = (params) => setQuery({ range: null, from: null, to: null, ...params }, { only: props.only });
const pick = () => from.value && to.value && go({ range: 'custom', from: from.value, to: to.value });
</script>

<template>
    <div class="flex max-w-full flex-wrap items-center gap-2">
        <div class="seg" role="group" aria-label="Period">
            <button
                v-for="(label, key) in options"
                :key="key"
                type="button"
                :class="{ on: range.key === key && !custom }"
                :aria-pressed="range.key === key"
                @click="go({ range: key })"
            >
                {{ label }}
            </button>
            <button type="button" :class="{ on: custom }" :aria-pressed="custom" @click="custom = !custom">
                <Icon name="calendar-event" :size="14" />Range
            </button>
        </div>
        <div v-if="custom" class="flex items-center gap-1.5">
            <input v-model="from" type="date" class="input input-sm w-auto" aria-label="From" @change="pick" />
            <span class="text-mut">to</span>
            <input v-model="to" type="date" class="input input-sm w-auto" aria-label="To" @change="pick" />
        </div>
    </div>
</template>
