<script setup>
import { computed } from 'vue';
import ChartCard from '@/components/charts/ChartCard.vue';
import Donut from '@/components/charts/Donut.vue';
import Funnel from '@/components/charts/Funnel.vue';
import HBars from '@/components/charts/HBars.vue';
import Lines from '@/components/charts/Lines.vue';
import { plural, shortDate } from '@/lib/format';
import { channels } from '@/lib/words';

const props = defineProps({ data: { type: Object, required: true }, period: { type: String, required: true } });
const name = (key) => channels[key]?.label ?? key;
const sources = computed(() => props.data.sources.map((s) => ({ label: s.label, value: s.count, color: channels[s.key]?.color })));
// At most five lines stay readable. The table has every channel.
const active = computed(() => {
    const totals = {};
    props.data.daily.forEach((day) => Object.entries(day.values).forEach(([key, n]) => (totals[key] = (totals[key] ?? 0) + n)));

    return Object.entries(totals)
        .sort((a, b) => b[1] - a[1])
        .map(([key]) => key);
});
const series = computed(() =>
    active.value.slice(0, 5).map((key) => ({ key, label: name(key), color: channels[key]?.color ?? 'var(--s0)' })),
);
const best = computed(() => [...props.data.sources].sort((a, b) => b.conversion - a.conversion));
const booked = computed(() =>
    props.data.funnel[0].value ? Math.round((props.data.funnel.at(-1).value / props.data.funnel[0].value) * 100) : 0,
);
</script>

<template>
    <div class="grid gap-4 lg:grid-cols-2">
        <ChartCard title="Leads by channel" :sub="period" :columns="['Channel', 'Leads']" :rows="sources.map((s) => [s.label, s.value])"
            ><Donut :items="sources" word="leads"
        /></ChartCard>
        <ChartCard
            title="Leads by day"
            sub="Last 14 days"
            :columns="['Day', ...active.map(name)]"
            :rows="data.daily.map((d) => [shortDate(d.day), ...active.map((key) => d.values[key] ?? 0)])"
        >
            <Lines v-if="series.length" :rows="data.daily.map((d) => ({ label: shortDate(d.day), values: d.values }))" :series="series" />
            <p v-else class="hint py-10 text-center">No leads in the last 14 days.</p>
        </ChartCard>
        <ChartCard
            title="From enquiry to booking"
            :sub="`${booked}% of enquiries were booked. ${period}`"
            :columns="['Step', 'Leads']"
            :rows="data.funnel.map((f) => [f.label, f.value])"
            ><Funnel :steps="data.funnel"
        /></ChartCard>
        <ChartCard
            title="Which channel books best"
            :sub="period"
            :columns="['Channel', 'Leads', 'Booked', 'Share']"
            :rows="best.map((s) => [s.label, s.count, s.won, `${s.conversion}%`])"
        >
            <HBars
                :items="best.map((s) => ({ label: s.label, value: s.conversion, text: `${s.won} of ${plural(s.count, 'lead')}` }))"
                :format="(v) => `${v}%`"
            />
        </ChartCard>
        <ChartCard
            class="lg:col-span-2"
            title="Why leads were lost"
            :sub="period"
            :columns="['Reason', 'Leads']"
            :rows="data.lost.map((l) => [l.reason, l.count])"
            ><HBars
                :items="data.lost.map((l) => ({ label: l.reason, value: l.count }))"
                color="var(--s0)"
                empty="No lost leads in this period."
        /></ChartCard>
    </div>
</template>
