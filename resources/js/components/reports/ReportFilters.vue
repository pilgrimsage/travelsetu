<script setup>
import { computed } from 'vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import { setQuery } from '@/lib/query';
import { priorities, risks } from '@/lib/reports';

/** One row of filters above a report. The choice lives in the address. */
const props = defineProps({ filters: { type: Object, required: true }, options: { type: Object, required: true }, search: Boolean });
const boxes = computed(() => [
    { key: 'team', any: 'All team', items: props.options.team },
    { key: 'stage', any: 'All stages', items: props.options.stages },
    { key: 'priority', any: 'All priorities', items: props.options.priorities },
    { key: 'source', any: 'All sources', items: props.options.sources },
    { key: 'destination', any: 'All destinations', items: props.options.destinations.map((place) => ({ value: place, label: place })) },
]);
const clear = () => setQuery(Object.fromEntries(Object.keys(props.filters).map((key) => [key, null])));
</script>

<template>
    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filters">
        <select
            v-for="box in boxes"
            :key="box.key"
            class="input input-sm w-[calc(50%-4px)] sm:w-auto sm:max-w-[190px]"
            :class="filters[box.key] && 'border-g500 bg-g50 font-semibold text-brand'"
            :aria-label="box.any"
            :value="filters[box.key] ?? ''"
            @change="setQuery({ [box.key]: $event.target.value })"
        >
            <option value="">{{ box.any }}</option>
            <option v-for="item in box.items" :key="item.value" :value="item.value">{{ item.label }}</option>
        </select>
        <SearchBox
            v-if="search"
            class="w-full sm:w-56"
            placeholder="Name, phone or place"
            :value="filters.q"
            @search="(q) => setQuery({ q })"
        />
        <button v-if="filters.risk" type="button" class="chip on" @click="setQuery({ risk: null })">
            <Icon :name="risks[filters.risk].icon" :size="14" />{{ risks[filters.risk].label }}<Icon name="x" :size="13" />
        </button>
        <button v-if="filters.lost" type="button" class="chip on" @click="setQuery({ lost: null })">
            <Icon name="circle-x" :size="14" />{{ filters.lost }}<Icon name="x" :size="13" />
        </button>
        <button v-if="Object.keys(filters).length" type="button" class="btn btn-plain btn-sm" @click="clear">
            <Icon name="x" :size="14" />Clear
        </button>
        <span v-if="filters.priority" class="sr-only">{{ priorities[filters.priority].label }}</span>
    </div>
</template>
