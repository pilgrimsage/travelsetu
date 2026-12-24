<script setup>
import { Head, Link } from '@inertiajs/vue3';
import Bars from '@/components/charts/Bars.vue';
import ChartCard from '@/components/charts/ChartCard.vue';
import Bar from '@/components/ui/Bar.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Stat from '@/components/ui/Stat.vue';
import PlatformLayout from '@/layouts/PlatformLayout.vue';
import { money, number, plural, shortMoney } from '@/lib/format';
import { states } from '@/lib/platform';

defineOptions({ layout: PlatformLayout });
defineProps({
    agencies: Number,
    by_status: Object,
    monthly_revenue: Number,
    yearly_revenue: Number,
    paid_this_month: Number,
    trials_ending: Number,
    new_this_month: Number,
    signups: Array,
    by_plan: Array,
    stopped: Array,
});
</script>

<template>
    <Head title="Overview" />
    <PageHead title="How TravelSetu is doing" sub="Agencies and what they pay. Travellers and messages are never shown here." />
    <p
        v-for="text in stopped"
        :key="text"
        role="alert"
        class="mb-3 flex items-start gap-3 rounded-xl bg-red-bg px-4 py-3 text-[13.5px] text-red"
    >
        <Icon name="alert-triangle" class="mt-0.5 shrink-0" /><span>{{ text }}</span>
    </p>
    <div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <Stat
            label="Agencies"
            :value="number(agencies)"
            :text="`${number(new_this_month)} new this month`"
            icon="building-store"
            :href="route('platform.agencies.index')"
        />
        <Stat
            label="Monthly revenue"
            :value="shortMoney(monthly_revenue)"
            :text="`${shortMoney(yearly_revenue)} a year`"
            icon="trending-up"
            tone="blue"
        />
        <Stat label="Paid this month" :value="shortMoney(paid_this_month)" text="Bills that came in" icon="coin" tone="purple" />
        <Stat
            label="Trials ending"
            :value="number(trials_ending)"
            text="In the next 7 days"
            icon="clock"
            tone="amber"
            :href="route('platform.agencies.index', { status: 'trial' })"
        />
    </div>
    <div class="grid items-start gap-3 lg:grid-cols-2">
        <ChartCard title="New agencies" sub="Last 6 months" :columns="['Month', 'Agencies']" :rows="signups.map((s) => [s.label, s.count])"
            ><Bars
                :rows="signups.map((s) => ({ label: s.label, values: { value: s.count } }))"
                :series="[{ key: 'value', label: 'New agencies', color: 'var(--s1)' }]"
        /></ChartCard>
        <section class="card">
            <h2 class="h3 mb-4">Which plan they are on</h2>
            <ul class="flex flex-col gap-4">
                <li v-for="plan in by_plan" :key="plan.name">
                    <p class="mb-1.5 flex justify-between text-[13px]">
                        <b>{{ plan.name }}</b><span class="text-ink3"
                            >{{ plural(plan.total, 'agency', 'agencies') }}, {{ number(plan.paying) }} paying</span
                        >
                    </p>
                    <Bar :value="agencies ? (plan.total / agencies) * 100 : 0" :label="`${plan.name}: ${plan.total}`" />
                </li>
            </ul>
            <h2 class="h3 mt-7 mb-2">By state</h2>
            <ul class="rows text-[13px]">
                <li v-for="([label, tone], key) in states" :key="key">
                    <Link
                        :href="route('platform.agencies.index', { status: key })"
                        class="flex w-full items-center justify-between py-1 hover:text-brand"
                        ><span class="flex items-center gap-2"><span class="size-2 rounded-full" :class="`dot-${tone}`" />{{ label }}</span
                        ><b class="num">{{ number(by_status[key] ?? 0) }}</b></Link
                    >
                </li>
            </ul>
        </section>
    </div>
    <p class="hint mt-4">Monthly revenue counts every paying agency, with yearly plans divided by twelve: {{ money(monthly_revenue) }}.</p>
</template>
