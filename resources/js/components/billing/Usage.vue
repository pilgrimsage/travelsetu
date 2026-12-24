<script setup>
import Bar from '@/components/ui/Bar.vue';
import { number } from '@/lib/format';

defineProps({ usage: { type: Object, required: true } });
const percent = (row) => (row.limit ? (row.used / row.limit) * 100 : 0);
</script>

<template>
    <ul class="flex flex-col gap-3.5">
        <li v-for="(row, key) in usage" :key="key">
            <p class="mb-1 flex justify-between gap-3 text-[13px]">
                <span>{{ row.label }}</span><b class="num font-semibold whitespace-nowrap"
                    >{{ number(row.used)
                    }}<span class="ml-1 font-normal text-ink3">{{ row.limit === null ? 'no limit' : `of ${number(row.limit)}` }}</span></b
                >
            </p>
            <Bar
                v-if="row.limit !== null"
                :value="percent(row)"
                :color="percent(row) >= 100 ? 'var(--color-red)' : percent(row) >= 80 ? 'var(--color-amber)' : 'var(--g500)'"
                :label="row.label"
            />
        </li>
    </ul>
</template>
