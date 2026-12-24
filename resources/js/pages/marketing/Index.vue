<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import OwnRules from '@/components/automations/OwnRules.vue';
import RuleRow from '@/components/automations/RuleRow.vue';
import Bars from '@/components/charts/Bars.vue';
import ChartCard from '@/components/charts/ChartCard.vue';
import Donut from '@/components/charts/Donut.vue';
import AdAccounts from '@/components/marketing/AdAccounts.vue';
import ChannelBadge from '@/components/ui/ChannelBadge.vue';
import DateRange from '@/components/ui/DateRange.vue';
import Empty from '@/components/ui/Empty.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Stat from '@/components/ui/Stat.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { campaignStatus, copyStatus, platforms as names, times } from '@/lib/campaigns';
import { ago, money, number, plural } from '@/lib/format';
import { setQuery } from '@/lib/query';

const props = defineProps({
    view: String,
    platform: String,
    range: Object,
    dearLead: Number,
    platforms: Array,
    total: Object,
    campaigns: Array,
    byPlatform: Array,
    insights: Array,
    activity: Array,
    sources: Array,
    rules: Array,
    own: Object,
    accounts: Array,
});
const ranges = { all: 'All time', week: 'This week', month: 'This month', last_90: '90 days', year: 'This year' };
const color = (key) => names[key]?.color ?? 'var(--s0)';
const top = computed(() => [...props.campaigns].filter((c) => c.spend > 0).sort((a, b) => b.return - a.return || b.leads - a.leads)[0]);
const flip = (c) =>
    router.post(route('marketing.status', c.id), { status: c.status === 'active' ? 'paused' : 'active' }, { preserveScroll: true });
</script>

<template>
    <PageHead title="Marketing" sub="Every campaign, what it cost and what it brought.">
        <DateRange :range="range" :options="ranges" />
        <a
            :href="
                route(
                    'marketing.export',
                    range.key === 'custom' ? { range: 'custom', from: range.from, to: range.to } : { range: range.key },
                )
            "
            class="btn btn-ghost btn-icon"
            aria-label="Download as Excel"
            title="Download as Excel"
            ><Icon name="download"
        /></a>
        <Link v-if="can('marketing', MAKE)" :href="route('marketing.create')" class="btn btn-cta"><Icon name="plus" />New campaign</Link>
    </PageHead>

    <div class="mb-4 grid grid-cols-2 gap-2.5 md:grid-cols-3 xl:grid-cols-5">
        <Stat label="Spent" :value="money(total.spend)" :text="`on ${plural(total.paid, 'paid campaign')}`" icon="coin" tone="green" />
        <Stat label="Leads" :value="number(total.leads)" text="enquiries these ads brought" icon="user-plus" tone="blue" />
        <Stat
            label="Cost for each lead"
            :value="total.cost_per_lead ? money(Math.round(total.cost_per_lead)) : 'No spend'"
            text="spend divided by leads"
            icon="target"
            :tone="total.cost_per_lead > dearLead ? 'red' : 'coral'"
        />
        <Stat label="Bookings" :value="number(total.bookings)" text="campaign leads who booked" icon="briefcase" tone="purple" />
        <Stat label="Return on spend" :value="times(total.return)" text="booked value divided by spend" icon="trending-up" tone="green" />
    </div>

    <div class="mb-4 flex flex-wrap items-center gap-2">
        <nav class="seg" aria-label="Platforms">
            <Link :href="route('marketing.index')" :class="{ on: view === 'campaigns' && !platform }" preserve-scroll
                ><Icon name="layout-dashboard" :size="15" />All</Link
            ><button
                v-for="p in platforms"
                :key="p.key"
                type="button"
                :class="{ on: platform === p.key && view === 'campaigns' }"
                @click="setQuery({ platform: p.key, view: null })"
            >
                <Icon :name="names[p.key]?.icon ?? 'speakerphone'" :size="15" />{{ p.label }}</button
            ><button type="button" :class="{ on: view === 'rules' }" @click="setQuery({ view: 'rules', platform: null })">
                <Icon name="wand" :size="15" />Rules and sources
            </button>
        </nav>
    </div>

    <AdAccounts :accounts="accounts" />

    <template v-if="view === 'campaigns'">
        <section class="card card-flush mb-4">
            <Empty
                v-if="!campaigns.length"
                icon="speakerphone"
                title="No campaign here"
                text="Add the ads you run, and see which ones bring bookings."
                ><Link v-if="can('marketing', MAKE)" :href="route('marketing.create')" class="btn btn-cta btn-sm">New campaign</Link></Empty
            >
            <div v-else class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Campaign</th>
                            <th class="max-sm:hidden">Platform</th>
                            <th class="max-sm:hidden">Status</th>
                            <th class="right">Spent</th>
                            <th class="right">Leads</th>
                            <th class="right">Bookings</th>
                            <th class="right">Each lead</th>
                            <th class="right">Return</th>
                            <th class="stay max-sm:hidden"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="c in campaigns" :key="c.id">
                            <td>
                                <Link :href="route('marketing.show', c.id)" class="row-link font-semibold">{{ c.name }}</Link><span
                                    class="hint block max-sm:hidden"
                                    >{{ c.type }}</span
                                ><span class="hint block sm:hidden"
                                    >{{ names[c.platform]?.label ?? c.platform }}, {{ campaignStatus[c.status].label.toLowerCase() }}</span
                                >
                            </td>
                            <td class="max-sm:hidden">
                                <span class="inline-flex items-center gap-1.5 whitespace-nowrap"
                                    ><Icon :name="names[c.platform]?.icon ?? 'speakerphone'" :size="16" />{{
                                        names[c.platform]?.label ?? c.platform
                                    }}</span
                                >
                            </td>
                            <td class="max-sm:hidden">
                                <span class="badge" :class="`tone-${campaignStatus[c.status].tone}`" :title="c.paused_reason">{{
                                    campaignStatus[c.status].label
                                }}</span><span
                                    v-if="c.trouble && c.status !== 'completed'"
                                    class="badge ml-1"
                                    :class="`tone-${copyStatus[c.trouble.status].tone}`"
                                    :title="c.trouble.note"
                                    >{{ copyStatus[c.trouble.status].label }}</span
                                >
                            </td>
                            <td class="right num font-semibold">{{ money(c.spend) }}</td>
                            <td class="right num">{{ number(c.leads) }}</td>
                            <td class="right num">{{ number(c.bookings) }}</td>
                            <td
                                class="right num font-semibold"
                                :class="c.cost_per_lead > dearLead ? 'text-red' : c.cost_per_lead ? 'text-brand' : 'text-mut'"
                            >
                                {{ c.cost_per_lead ? money(Math.round(c.cost_per_lead)) : c.spend ? 'No leads' : 'Free' }}
                            </td>
                            <td
                                class="right num font-semibold"
                                :class="c.return === null ? 'text-mut' : c.return >= 1 ? 'text-brand' : 'text-red'"
                            >
                                {{ times(c.return) }}
                            </td>
                            <td class="stay max-sm:hidden">
                                <button
                                    v-if="can('marketing', CHECK) && ['active', 'paused'].includes(c.status)"
                                    type="button"
                                    class="btn btn-ghost btn-icon"
                                    :aria-label="`${c.status === 'active' ? 'Pause' : 'Resume'} ${c.name}`"
                                    :title="c.status === 'active' ? 'Pause' : 'Resume'"
                                    @click="flip(c)"
                                >
                                    <Icon :name="c.status === 'active' ? 'player-pause' : 'player-play'" :size="15" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="mb-4 grid items-start gap-4 lg:grid-cols-2 xl:grid-cols-3">
            <ChartCard title="Leads by platform" :columns="['Platform', 'Leads']" :rows="byPlatform.map((p) => [p.label, number(p.leads)])"
                ><Donut :items="byPlatform.map((p) => ({ label: p.label, value: p.leads, color: color(p.key) }))" word="leads"
            /></ChartCard>
            <ChartCard
                title="Leads and bookings"
                :columns="['Platform', 'Leads', 'Bookings', 'Spent']"
                :rows="byPlatform.map((p) => [p.label, number(p.leads), number(p.bookings), money(p.spend)])"
                ><Bars
                    :rows="byPlatform.map((p) => ({ label: p.label, values: { leads: p.leads, bookings: p.bookings } }))"
                    :series="[
                        { key: 'leads', label: 'Leads', color: 'var(--s1)' },
                        { key: 'bookings', label: 'Bookings', color: 'var(--s3)' },
                    ]"
            /></ChartCard>
            <section class="card">
                <h2 class="h3 mb-3">Best campaign</h2>
                <template v-if="top"
                    ><Link :href="route('marketing.show', top.id)" class="font-serif text-[22px] leading-tight hover:text-brand">{{
                        top.name
                    }}</Link>
                    <p class="hint">{{ names[top.platform]?.label }}, {{ campaignStatus[top.status].label.toLowerCase() }}</p>
                    <dl class="my-4 grid grid-cols-3 gap-2 text-center">
                        <div class="panel !px-2">
                            <dt class="hint">Return</dt>
                            <dd class="num text-[18px] font-semibold text-brand">{{ times(top.return) }}</dd>
                        </div>
                        <div class="panel !px-2">
                            <dt class="hint">Leads</dt>
                            <dd class="num text-[18px] font-semibold">{{ top.leads }}</dd>
                        </div>
                        <div class="panel !px-2">
                            <dt class="hint">Bookings</dt>
                            <dd class="num text-[18px] font-semibold">{{ top.bookings }}</dd>
                        </div>
                    </dl>
                    <Link :href="route('marketing.show', top.id)" class="btn btn-ghost btn-sm w-full">Open the full report</Link></template
                ><Empty v-else small icon="target" title="Nothing to compare yet" text="Add spend to a campaign first." />
            </section>
        </div>
        <div class="grid items-start gap-4 lg:grid-cols-2">
            <section class="card">
                <h2 class="h3 mb-1">What happened</h2>
                <Empty v-if="!activity.length" small icon="clock" title="Nothing yet" />
                <ul v-else class="rows text-[13px]">
                    <li v-for="(a, i) in activity" :key="i">
                        <Link :href="a.url" class="flex min-w-0 items-start gap-2.5 hover:text-brand"
                            ><span class="flex size-7 shrink-0 items-center justify-center rounded-lg" :class="`tone-${a.tone}`"
                                ><Icon :name="a.icon" :size="14" /></span
                            ><span>{{ a.text }}</span></Link
                        ><span class="hint shrink-0">{{ ago(a.at) }}</span>
                    </li>
                </ul>
            </section>
            <section class="card">
                <h2 class="h3 mb-1">What the numbers say</h2>
                <p class="hint mb-2">Worked out from your spend and leads.</p>
                <ul class="flex flex-col gap-2.5 text-[13px]">
                    <li v-for="line in insights" :key="line" class="flex gap-2.5">
                        <Icon name="bulb" :size="16" class="mt-0.5 shrink-0 text-g500" />{{ line }}
                    </li>
                    <li v-if="!insights.length" class="hint">Add spend to a campaign to compare them.</li>
                </ul>
            </section>
        </div>
    </template>

    <template v-else>
        <section class="card mb-4">
            <h2 class="h3">Rules that watch your ads</h2>
            <p class="hint">
                {{
                    accounts.length
                        ? 'They look twice an hour, change the ad in your ad account and email the owner why.'
                        : 'They look twice an hour and email the owner. Without a connected ad account they only change the campaign here, so somebody has to change the ad itself.'
                }}
            </p>
            <ul class="mt-2">
                <RuleRow v-for="rule in rules" :key="rule.id" :rule="rule" url="marketing.rule" :disabled="!can('marketing', CHECK)" />
            </ul>
        </section>
        <OwnRules v-if="own" :own="own" class="mb-4" />
        <section class="card card-flush">
            <header class="px-5 pt-4 pb-3">
                <h2 class="h3">Where every lead came from</h2>
                <p class="hint">Paid or not, {{ range.label.toLowerCase() }}.</p>
            </header>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Source</th>
                            <th>Came in on</th>
                            <th class="right">Leads</th>
                            <th class="right">Bookings</th>
                            <th class="right">Booked</th>
                            <th class="right">Spent</th>
                            <th class="right">Revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="s in sources" :key="s.source">
                            <td class="font-semibold">{{ s.source }}</td>
                            <td><ChannelBadge :channel="s.channel" /></td>
                            <td class="right num">{{ s.leads }}</td>
                            <td class="right num">{{ s.bookings }}</td>
                            <td class="right num">{{ s.conversion }}%</td>
                            <td class="right num">{{ s.spend ? money(s.spend) : 'Free' }}</td>
                            <td class="right num font-semibold">{{ s.revenue ? money(s.revenue) : '' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>
    </template>
</template>
