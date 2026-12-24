<script setup>
import { ref } from 'vue';

/** A card with a chart, and the same numbers as a table one click away. */
defineProps({
    title: { type: String, required: true },
    sub: { type: String, default: '' },
    columns: { type: Array, default: () => [] },
    rows: { type: Array, default: () => [] },
});
const asTable = ref(false);
</script>

<template>
    <section class="card">
        <header class="mb-4 flex items-start gap-3">
            <div class="min-w-0 flex-1">
                <h2 class="h3">{{ title }}</h2>
                <p v-if="sub" class="hint">{{ sub }}</p>
            </div>
            <slot name="actions" />
            <button
                v-if="rows.length"
                type="button"
                class="btn btn-ghost btn-icon"
                :aria-pressed="asTable"
                :aria-label="asTable ? 'Show the chart' : 'Show as a table'"
                :title="asTable ? 'Show the chart' : 'Show as a table'"
                @click="asTable = !asTable"
            >
                <Icon :name="asTable ? 'chart-bar' : 'table'" :size="16" />
            </button>
        </header>
        <div v-if="asTable" class="table-wrap -mx-[22px] -mb-5">
            <table class="table">
                <thead>
                    <tr>
                        <th v-for="(column, i) in columns" :key="column" scope="col" :class="i && 'right'">{{ column }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row[0]">
                        <td v-for="(cell, i) in row" :key="i" :class="i && 'right num'">{{ cell }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <slot v-else />
    </section>
</template>
