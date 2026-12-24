<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Bars from '@/components/charts/Bars.vue';
import ChartCard from '@/components/charts/ChartCard.vue';
import HBars from '@/components/charts/HBars.vue';
import LeadRows from '@/components/reports/LeadRows.vue';
import MetricCards from '@/components/reports/MetricCards.vue';
import ProfitView from '@/components/reports/ProfitView.vue';
import ReportFilters from '@/components/reports/ReportFilters.vue';
import SavedReports from '@/components/reports/SavedReports.vue';
import Stages from '@/components/reports/Stages.vue';
import Tiles from '@/components/reports/Tiles.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Bar from '@/components/ui/Bar.vue';
import DateRange from '@/components/ui/DateRange.vue';
import Empty from '@/components/ui/Empty.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Stat from '@/components/ui/Stat.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { allows, can, CHECK } from '@/lib/access';
import { date, dateTime, longDate, money, number, plural, shortMoney } from '@/lib/format';
import { behind, priorities, risks, tabs as names } from '@/lib/reports';
import { setQuery } from '@/lib/query';
import { channels } from '@/lib/words';

const props = defineProps({
    tab: String,
    range: Object,
    filters: Object,
    options: Object,
    data: Object,
    profit: Object,
    saved: Array,
    rows: Object,
    matching: Number,
});
const report = computed(() => ({ range: props.range, filters: props.filters }));
const tabs = computed(() => Object.fromEntries(Object.entries(names).filter(([key]) => key !== 'profit' || can('payments', CHECK))));
const locked = computed(() => ['profit', 'custom'].includes(props.tab) && !allows('reports.advanced'));
const has = (part) => props.data && props.data[part] !== undefined;

const tiles = (list, looks, filter) =>
    list.map((item) => ({ ...item, ...looks[item.key], href: behind(report.value, { [filter]: item.key }) }));
const lostTones = ['red', 'amber', 'blue', 'gray'];
const lost = computed(() => {
    const rows = props.data.lostReasons;
    return rows.slice(0, 4).map((row, i) => ({
        key: row.reason,
        label: row.reason,
        count: row.count,
        percent: row.percent,
        icon: 'circle-x',
        tone: lostTones[i],
        href: behind(report.value, { lost: row.reason }),
    }));
});
const sources = computed(() =>
    props.data.sources.map((s) => ({
        label: s.label,
        value: s.count,
        text: `${s.conversion}% booked`,
        color: channels[s.key]?.color,
        href: behind(report.value, { source: s.key }),
    })),
);
const places = computed(() =>
    props.data.destinations.map((d) => ({
        label: d.label,
        value: d.revenue,
        text: plural(d.leads, 'lead'),
        href: behind(report.value, { destination: d.key }),
    })),
);
const moneyRows = computed(() =>
    props.data.money.map((m) => ({
        label: m.label,
        value: m.amount,
        href: m.key === 'pipeline' ? behind(report.value, { priority: 'hot' }) : can('payments') ? route('payments.index') : undefined,
    })),
);
const weeks = computed(() =>
    props.data.weekly.map((w) => ({ label: w.label, note: `Week of ${longDate(w.week)}`, values: { leads: w.leads, won: w.won } })),
);
const series = [
    { key: 'leads', label: 'Enquiries', color: 'var(--s1)' },
    { key: 'won', label: 'Bookings', color: 'var(--s3)' },
];
const segments = computed(() =>
    props.data.customers.segments.map((s) => ({
        label: s.label,
        value: s.count,
        href: can('customers') ? route('customers.index', { segment: s.key }) : undefined,
    })),
);
</script>

<template>
    <PageHead title="Reports" sub="What came in, what was booked and what is still open. Every number opens the leads behind it.">
        <DateRange
            v-if="tab !== 'custom' || !locked"
            :range="range"
            :options="{ week: 'Week', month: 'Month', last_90: '90 days', year: 'Year', all: 'All time' }"
        />
    </PageHead>

    <nav class="card card-sm scroll-thin mb-3 flex gap-1 overflow-x-auto !p-1.5" aria-label="Reports">
        <button
            v-for="([label, icon], key) in tabs"
            :key="key"
            type="button"
            class="tab-pill"
            :class="{ on: tab === key }"
            :aria-current="tab === key ? 'page' : undefined"
            @click="setQuery({ tab: key === 'overview' ? null : key, sort: null })"
        >
            <Icon :name="icon" :size="15" />{{ label }}
        </button>
    </nav>
    <ReportFilters v-if="tab !== 'profit' && !locked" class="mb-4" :filters="filters" :options="options" :search="tab === 'everyone'" />

    <section v-if="locked" class="card">
        <Empty
            icon="lock"
            :title="`${names[tab][0]} is part of the Scale plan`"
            text="See what every trip leaves over, and save your own reports with the numbers and columns you pick."
            ><Link v-if="can('settings', CHECK)" :href="route('billing.show')" class="btn btn-cta">See the plans</Link></Empty
        >
    </section>
    <ProfitView v-else-if="tab === 'profit' && profit" :profit="profit" :report="report" />
    <SavedReports v-else-if="tab === 'custom' && saved" :saved="saved" :report="report" :options="options" :count="matching ?? 0" />
    <LeadRows v-else-if="tab === 'everyone' && rows" :rows="rows" :report="report" />

    <div v-else class="grid gap-4">
        <MetricCards
            v-if="has('metrics')"
            :values="data.metrics"
            :show="['sales', 'revenue', 'conversion', 'due', 'hot', 'overdue']"
            :report="report"
        />

        <div v-if="has('customers')" class="grid grid-cols-2 gap-2.5 lg:grid-cols-4">
            <Stat label="Customers" :value="number(data.customers.total)" text="booked at least once" icon="users" />
            <Stat
                label="Came back"
                :value="data.customers.again_percent === null ? 'Nobody yet' : `${data.customers.again_percent}%`"
                :text="`${plural(data.customers.again, 'person', 'people')} with two trips or more`"
                icon="repeat"
                tone="purple"
            />
            <Stat
                label="Average spent"
                :value="data.customers.average === null ? 'Nothing yet' : shortMoney(data.customers.average)"
                text="over all their trips"
                icon="coin"
                tone="amber"
            />
            <Stat label="Trip ahead" :value="number(data.customers.coming)" text="leaving soon or away now" icon="plane" tone="blue" />
        </div>

        <section v-if="has('funnel')" class="card">
            <header class="mb-4 flex flex-wrap items-start gap-3">
                <div class="min-w-52 flex-1">
                    <h2 class="h3">Sales funnel</h2>
                    <p class="hint">Your leads from first message to booking. A lead can count in more than one step.</p>
                </div>
                <Link v-if="can('funnel')" :href="route('funnel')" class="btn btn-ghost btn-sm">Change the steps</Link>
            </header>
            <Stages :steps="data.funnel" :report="report" />
        </section>

        <ChartCard
            v-if="has('weekly')"
            title="Week by week"
            sub="The last 12 weeks"
            :columns="['Week from', 'Enquiries', 'Bookings']"
            :rows="data.weekly.map((w) => [date(w.week), w.leads, w.won])"
            ><Bars :rows="weeks" :series="series" :height="190"
        /></ChartCard>

        <div
            v-if="has('priorities') || has('team')"
            class="grid items-start gap-4"
            :class="has('priorities') && has('team') && 'lg:grid-cols-2'"
        >
            <section v-if="has('priorities')" class="card">
                <h2 class="h3">Lead priority</h2>
                <p class="hint mb-3.5">From what they did, not from a guess. Hot means a quote is out.</p>
                <Tiles :tiles="tiles(data.priorities, priorities, 'priority')" />
            </section>
            <section v-if="has('team') && tab === 'overview'" class="card">
                <header class="mb-1 flex items-start gap-3">
                    <div class="flex-1">
                        <h2 class="h3">Your team</h2>
                        <p class="hint">Leads and bookings by person</p>
                    </div>
                    <button type="button" class="link text-[13px]" @click="setQuery({ tab: 'team' })">Team report</button>
                </header>
                <ul class="rows">
                    <li v-for="p in data.team" :key="p.id" class="!p-0">
                        <Link :href="behind(report, { team: p.id })" class="flex w-full items-center gap-3 py-2.5 hover:opacity-80"
                            ><Avatar :name="p.name" :size="32" /><span class="min-w-0 flex-1"
                                ><span class="flex items-baseline justify-between gap-2 text-[13px]"
                                    ><b class="truncate font-semibold">{{ p.name }}</b
                                    ><span class="num whitespace-nowrap text-ink3">{{ p.won }} of {{ p.leads }} booked</span></span
                                ><Bar
                                    class="mt-1.5"
                                    :value="p.conversion"
                                    color="var(--s3)"
                                    :label="`${p.name}, share of leads booked`" /></span
                        ></Link>
                    </li>
                </ul>
            </section>
        </div>

        <section v-if="tab === 'team' && has('team')" class="card card-flush">
            <header class="px-5 py-4">
                <h2 class="h3">Team</h2>
                <p class="hint">Leads, bookings and reply speed for each person.</p>
            </header>
            <Empty v-if="!data.team.length" small icon="users" title="No leads in this period" />
            <div v-else class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Person</th>
                            <th class="right">Leads</th>
                            <th class="right">Booked</th>
                            <th class="min-w-40">Conversion</th>
                            <th class="right">Revenue</th>
                            <th class="right">First reply in</th>
                            <th class="right">Overdue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in data.team" :key="p.id">
                            <td>
                                <span class="flex items-center gap-2.5"
                                    ><Avatar :name="p.name" :size="34" /><span class="min-w-0"
                                        ><Link :href="behind(report, { team: p.id })" class="font-semibold hover:underline">{{
                                            p.name
                                        }}</Link
                                        ><span class="hint block">{{ [p.role, p.speciality].filter(Boolean).join(', ') }}</span></span
                                    ></span
                                >
                            </td>
                            <td class="right num">{{ p.leads }}</td>
                            <td class="right num">
                                <Link :href="behind(report, { team: p.id, priority: 'won' })" class="hover:underline">{{ p.won }}</Link>
                            </td>
                            <td>
                                <span class="flex items-center gap-2.5"
                                    ><Bar class="flex-1" :value="p.conversion" color="var(--s3)" :label="`${p.name}, conversion`" /><b
                                        class="num w-9 text-right font-semibold"
                                        >{{ p.conversion }}%</b
                                    ></span
                                >
                            </td>
                            <td class="right num font-semibold">{{ p.revenue ? money(p.revenue) : '' }}</td>
                            <td class="right num whitespace-nowrap">{{ p.reply_minutes === null ? '' : `${p.reply_minutes} min` }}</td>
                            <td class="right num">
                                <Link v-if="p.overdue" :href="behind(report, { team: p.id, risk: 'overdue' })" class="badge tone-red">{{
                                    p.overdue
                                }}</Link>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div v-if="has('risks')" class="grid items-start gap-4 lg:grid-cols-2">
            <section class="card">
                <h2 class="h3">Follow-up risk</h2>
                <p class="hint mb-3.5">Leads that need someone</p>
                <Tiles :tiles="tiles(data.risks, risks, 'risk')" />
            </section>
            <section class="card">
                <h2 class="h3">Why leads were lost</h2>
                <p class="hint mb-3.5">
                    {{
                        data.lostReasons.length > 4
                            ? `The four most common of ${data.lostReasons.length} reasons`
                            : 'Reasons written down when a lead was closed'
                    }}
                </p>
                <p v-if="!lost.length" class="hint py-4">Nothing was lost in this period.</p>
                <Tiles v-else :tiles="lost" />
            </section>
        </div>

        <div
            v-if="has('sources') || has('destinations') || has('money')"
            class="grid items-start gap-4"
            :class="[has('destinations') && 'lg:grid-cols-2', has('sources') && (has('money') || has('customers')) && 'xl:grid-cols-3']"
        >
            <ChartCard
                v-if="has('sources')"
                title="Where leads come from"
                sub="Leads by source"
                :columns="['Source', 'Leads', 'Booked', 'Conversion']"
                :rows="data.sources.map((s) => [s.label, s.count, s.won, `${s.conversion}%`])"
                ><HBars :items="sources"
            /></ChartCard>
            <ChartCard
                v-if="has('destinations')"
                title="Best destinations"
                sub="By money booked"
                :columns="['Destination', 'Leads', 'Booked', 'Revenue']"
                :rows="data.destinations.map((d) => [d.label, d.leads, d.won, money(d.revenue)])"
                ><HBars :items="places" :format="shortMoney" color="var(--s3)"
            /></ChartCard>
            <ChartCard
                v-if="has('money')"
                title="Money in and expected"
                sub="Invoices, and quotes to hot leads"
                :columns="['State', 'Amount']"
                :rows="data.money.map((m) => [m.label, money(m.amount)])"
                ><HBars :items="moneyRows" :format="shortMoney" color="var(--s1)"
            /></ChartCard>
            <ChartCard
                v-if="has('customers')"
                title="Kinds of customers"
                sub="One person can be in several"
                :columns="['Kind', 'People']"
                :rows="data.customers.segments.map((s) => [s.label, s.count])"
                ><HBars :items="segments" color="var(--s2)"
            /></ChartCard>
        </div>

        <section v-if="has('customers')" class="card card-flush">
            <header class="px-5 py-4">
                <h2 class="h3">Who spends most</h2>
                <p class="hint">Money received over all their trips</p>
            </header>
            <Empty
                v-if="!data.customers.top.length"
                small
                icon="users"
                title="No customer in this set"
                text="Pick a longer period or clear a filter."
            />
            <div v-else class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th class="right">Trips</th>
                            <th class="right">Spent</th>
                            <th>Last trip</th>
                            <th>Next trip</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in data.customers.top" :key="c.id">
                            <td>
                                <span class="flex items-center gap-2.5"
                                    ><Avatar :name="c.name" :size="32" /><span
                                        ><component
                                            :is="can('customers') ? Link : 'span'"
                                            :href="can('customers') ? route('customers.show', c.id) : undefined"
                                            class="font-semibold hover:underline"
                                            >{{ c.name }}</component
                                        ><span class="hint block">{{ c.city }}</span></span
                                    ></span
                                >
                            </td>
                            <td class="right num">{{ c.trips }}</td>
                            <td class="right num font-semibold">{{ money(c.spent) }}</td>
                            <td>
                                {{ c.last }}<span v-if="c.back_on" class="hint block">{{ date(c.back_on) }}</span>
                            </td>
                            <td class="whitespace-nowrap">{{ date(c.next_on) }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section v-if="has('hot')" class="card card-flush">
            <header class="flex items-start gap-3 px-5 py-4">
                <div class="flex-1">
                    <h2 class="h3">Hot leads</h2>
                    <p class="hint">The biggest open quotes</p>
                </div>
                <Link :href="behind(report, { priority: 'hot' })" class="link text-[13px]">All hot leads</Link>
            </header>
            <Empty v-if="!data.hot.length" small icon="flame" title="No hot lead right now" text="A lead turns hot when a quote is out." />
            <div v-else class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Destination</th>
                            <th>Status</th>
                            <th>Owner</th>
                            <th class="right">Quoted</th>
                            <th>Next action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="lead in data.hot" :key="lead.id">
                            <td>
                                <component
                                    :is="can('leads') ? Link : 'span'"
                                    :href="can('leads') ? route('leads.show', lead.id) : undefined"
                                    class="font-semibold hover:underline"
                                    >{{ lead.name }}</component
                                >
                            </td>
                            <td class="text-ink2">{{ lead.destination }}</td>
                            <td><StatusBadge set="leadStatus" :value="lead.status" /></td>
                            <td class="whitespace-nowrap text-ink2">{{ lead.owner }}</td>
                            <td class="right num font-semibold">{{ lead.value ? money(lead.value) : '' }}</td>
                            <td class="max-w-72">
                                <span class="line-clamp-2">{{ lead.next }}</span><span v-if="lead.follow_up" class="hint">{{
                                    dateTime(lead.follow_up)
                                }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</template>
