<script setup>
import { computed } from 'vue';
import Stat from '@/components/ui/Stat.vue';
import { can } from '@/lib/access';
import { behind, metrics } from '@/lib/reports';

/** Headline numbers. Each one opens the leads behind it. */
const props = defineProps({
    values: { type: Object, required: true },
    show: { type: Array, required: true },
    report: { type: Object, required: true },
    link: { type: Boolean, default: true },
});
const cards = computed(() =>
    props.show
        .filter((key) => props.values[key])
        .map((key) => {
            const metric = metrics[key];
            const { value, change } = props.values[key];
            const href = !props.link
                ? null
                : metric.page
                  ? can(metric.page[0])
                      ? route(metric.page[1])
                      : null
                  : behind(props.report, metric.leads);
            const text = metric.now
                ? 'as of now'
                : change === null
                  ? props.report.range.from
                      ? 'nothing earlier to compare'
                      : 'all dates'
                  : `${change > 0 ? 'up' : change < 0 ? 'down' : ''} ${Math.abs(change)}% on the period before`.trim();

            return { key, label: metric.label, value: metric.format(value), href, text, up: change > 0, down: change < 0 && !metric.now };
        }),
);
</script>

<template>
    <div class="grid grid-cols-2 gap-2.5 md:grid-cols-3" :class="cards.length > 4 ? 'xl:grid-cols-6' : 'xl:grid-cols-4'">
        <Stat v-for="card in cards" :key="card.key" :label="card.label" :value="card.value" :href="card.href">
            <span class="inline-flex items-start gap-1" :class="card.up ? 'text-g700' : card.down ? 'text-red' : ''"
                ><Icon v-if="card.up || card.down" :name="card.up ? 'trending-up' : 'trending-down'" :size="13" class="mt-0.5 shrink-0" />{{
                    card.text
                }}</span
            >
        </Stat>
    </div>
</template>
