<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import Bars from '@/components/charts/Bars.vue';
import ChartCard from '@/components/charts/ChartCard.vue';
import Empty from '@/components/ui/Empty.vue';
import Stat from '@/components/ui/Stat.vue';
import { date, money, monthName, plural, shortMoney } from '@/lib/format';
import { scope } from '@/lib/reports';

/** Profit and loss by departure month, and trip by trip. */
const props = defineProps({ profit: { type: Object, required: true }, report: { type: Object, required: true } });
const total = computed(() => props.profit.total);
const share = (value) => (value === null ? '' : `${value}%`);
const month = (key) => monthName(`${key}-01`);
const chart = computed(() =>
    props.profit.months.map((m) => ({
        label: month(m.month).slice(0, 3),
        note: month(m.month),
        values: { sell: m.sell, cost: m.cost, keep: Math.max(0, m.keep) },
    })),
);
const series = [
    { key: 'sell', label: 'Sold', color: 'var(--s1)' },
    { key: 'cost', label: 'Cost', color: 'var(--s2)' },
    { key: 'keep', label: 'You kept', color: 'var(--s3)' },
];
const tone = (value) => (value > 0 ? 'text-g700' : value < 0 ? 'text-red' : 'text-ink3');
const page = (trip) => route('payments.show', { trip: trip.id, view: 'profit' });
const open = (trip, event) => !event.target.closest('a') && router.visit(page(trip));
</script>

<template>
    <div class="mb-3 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
        <Stat label="Sold" :value="shortMoney(total.sell)" :text="plural(total.trips, 'priced trip')" icon="arrow-down-right" tone="blue" />
        <Stat label="Cost" :value="shortMoney(total.cost)" text="paid to suppliers" icon="arrow-up-right" tone="coral" />
        <Stat
            label="Refunds and discounts"
            :value="shortMoney(total.refunds)"
            :text="total.extras ? `and ${shortMoney(total.extras)} extra charges` : 'from the ledger'"
            icon="arrow-back-up"
            tone="amber"
        />
        <Stat
            label="You kept"
            :value="shortMoney(total.keep)"
            :text="total.margin === null ? 'No priced trip yet' : `${total.margin}% margin`"
            icon="trending-up"
            tone="green"
        />
    </div>
    <p class="mb-4 flex items-start gap-2 text-[12.5px] text-ink3">
        <Icon name="info-circle" :size="15" class="mt-px shrink-0" />
        <span
            >You kept = sold, less cost, plus extra charges, less refunds and discounts. Only trips with both a cost and a selling price
            count.<b v-if="total.unpriced" class="text-ink">
                {{ plural(total.unpriced, 'trip') }} below {{ total.unpriced === 1 ? 'needs' : 'need' }} a price first.</b
            ></span
        >
    </p>
    <Empty
        v-if="!profit.trips.length"
        icon="trending-up"
        title="No trip leaves in this period"
        text="Trips count in the month they depart. Pick a longer period."
        class="card"
    />
    <template v-else>
        <ChartCard
            v-if="chart.length"
            class="mb-4"
            title="By month"
            sub="In the month the trip leaves"
            :columns="['Month', 'Trips', 'Sold', 'Cost', 'Refunds', 'You kept', 'Margin']"
            :rows="
                profit.months.map((m) => [
                    month(m.month),
                    m.trips,
                    money(m.sell),
                    money(m.cost),
                    m.refunds ? money(m.refunds) : '',
                    money(m.keep),
                    share(m.margin),
                ])
            "
        >
            <Bars :rows="chart" :series="series" :height="200" :format="money" :axis="shortMoney" />
        </ChartCard>
        <section class="card card-flush">
            <header class="flex flex-wrap items-center gap-3 px-5 py-4">
                <div class="mr-auto">
                    <h2 class="h3">Every trip</h2>
                    <p class="hint">Open a trip to see or change its costs.</p>
                </div>
                <a
                    :href="route('reports.export', { kind: 'profit', ...scope({ range: report.range, filters: {} }) })"
                    class="btn btn-ghost btn-sm"
                    ><Icon name="download" :size="15" />Download</a
                >
            </header>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Trip</th>
                            <th>Leaves</th>
                            <th class="right">Sold</th>
                            <th class="right">Cost</th>
                            <th class="right">Refunds</th>
                            <th class="right">You kept</th>
                            <th class="right">Margin</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="trip in profit.trips" :key="trip.id" class="row-link" @click="open(trip, $event)">
                            <td>
                                <Link :href="page(trip)" class="font-semibold hover:underline">{{ trip.customer }}</Link><span
                                    class="hint block"
                                    >{{ trip.title }}</span
                                >
                            </td>
                            <td class="whitespace-nowrap">{{ date(trip.starts_on) }}</td>
                            <td class="right num">{{ trip.sell ? money(trip.sell) : '' }}</td>
                            <td class="right num">{{ trip.cost ? money(trip.cost) : '' }}</td>
                            <td class="right num">{{ trip.refunds ? money(trip.refunds) : '' }}</td>
                            <template v-if="trip.is_priced"
                                ><td class="right num font-semibold" :class="tone(trip.keep)">{{ money(trip.keep) }}</td>
                                <td class="right num">{{ share(trip.margin) }}</td></template
                            >
                            <td v-else colspan="2" class="right">
                                <span class="badge tone-amber whitespace-nowrap">{{
                                    trip.cost ? 'Add a selling price' : 'Add the cost'
                                }}</span>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot v-if="total.trips > 1">
                        <tr class="font-semibold">
                            <td>Total</td>
                            <td />
                            <td class="right num">{{ money(total.sell) }}</td>
                            <td class="right num">{{ money(total.cost) }}</td>
                            <td class="right num">{{ total.refunds ? money(total.refunds) : '' }}</td>
                            <td class="right num" :class="tone(total.keep)">{{ money(total.keep) }}</td>
                            <td class="right num">{{ share(total.margin) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </section>
    </template>
</template>
