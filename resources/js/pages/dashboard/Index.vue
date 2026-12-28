<script setup>
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Bars from '@/components/charts/Bars.vue';
import ChartCard from '@/components/charts/ChartCard.vue';
import Donut from '@/components/charts/Donut.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Bar from '@/components/ui/Bar.vue';
import ChannelBadge from '@/components/ui/ChannelBadge.vue';
import DateRange from '@/components/ui/DateRange.vue';
import Empty from '@/components/ui/Empty.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Ring from '@/components/ui/Ring.vue';
import Stat from '@/components/ui/Stat.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can } from '@/lib/access';
import { ago, minutes, money, nights, number, plural, shortDate, shortMoney } from '@/lib/format';
import { channels } from '@/lib/words';

const props = defineProps({
    range: Object,
    onboarding: Object,
    journey: Array,
    cards: Object,
    calls: Object,
    spend: Object,
    weekly: Array,
    sources: Array,
    recent: Array,
    automations: Array,
});
const page = usePage();
const savingSetup = ref(false);
const reviewSetup = ref(false);
const skipped = computed(() =>
    props.onboarding.steps
        .filter((step) => !step.done && page.props.auth.preferences?.setup_skipped?.includes(step.key))
        .map((step) => step.key),
);
const remaining = computed(() => props.onboarding.steps.length - props.onboarding.done - skipped.value.length);
function toggleStep(key) {
    if (savingSetup.value) return;
    const next = skipped.value.includes(key) ? skipped.value.filter((item) => item !== key) : [...skipped.value, key];
    savingSetup.value = true;
    router.patch(
        route('preferences.update'),
        { setup_skipped: next },
        {
            preserveScroll: true,
            onFinish: () => (savingSetup.value = false),
        },
    );
}
const firstName = computed(() => usePage().props.auth.name.split(' ')[0]);
const sourceItems = computed(() =>
    props.sources.map((s) => ({ label: channels[s.key]?.label ?? s.label, value: s.count, color: channels[s.key]?.color })),
);
const period = { week: 'Week', month: 'Month', last_30: '30 days', year: 'Year', all: 'All time' };
</script>

<template>
    <Head title="Dashboard" />
    <PageHead title="Dashboard" sub="Here is what happened, and what needs you next.">
        <template #title>Namaste, {{ firstName }}</template>
        <DateRange :range="range" :options="period" />
    </PageHead>

    <section v-if="can('settings') && onboarding.done < onboarding.steps.length" class="deep mb-4 rounded-[20px] p-5 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-serif text-[22px]">{{ remaining ? 'Finish setting up your agency' : 'Setup checklist reviewed' }}</h2>
                <p class="text-[13px] text-g200">{{ onboarding.done }} done · {{ skipped.length }} skipped · {{ remaining }} remaining</p>
            </div>
            <button
                v-if="!remaining"
                type="button"
                class="text-sm underline"
                :aria-expanded="reviewSetup"
                @click="reviewSetup = !reviewSetup"
            >
                {{ reviewSetup ? 'Close checklist' : 'Review skipped steps' }}
            </button>
        </div>
        <template v-if="remaining || reviewSetup">
            <p class="mt-2 text-sm text-g200">Skipping affects only your checklist. You can set up any service later.</p>
            <div class="mt-4 grid grid-cols-2 gap-2.5 md:grid-cols-3 xl:grid-cols-6">
                <div v-for="step in onboarding.steps" :key="step.key" class="flex flex-col rounded-2xl bg-white/10 p-3.5">
                    <Link :href="route('settings.show', step.tab)" class="flex-1 hover:underline">
                        <span class="block text-[13px] font-semibold">{{ step.title }}</span>
                        <span class="block text-[11.5px] text-g200">{{
                            step.done ? 'Done' : skipped.includes(step.key) ? 'Skipped' : step.text
                        }}</span>
                    </Link>
                    <button
                        v-if="!step.done"
                        type="button"
                        class="mt-3 text-left text-xs underline"
                        :disabled="savingSetup"
                        :aria-label="(skipped.includes(step.key) ? 'Restore ' : 'Skip ') + step.title"
                        @click="toggleStep(step.key)"
                    >
                        {{ skipped.includes(step.key) ? 'Restore' : 'Skip for now' }}
                    </button>
                </div>
            </div>
            <Bar class="mt-4 !bg-white/15" :value="onboarding.percent" color="var(--g400)" label="Setup done" />
        </template>
    </section>

    <section class="card mb-4">
        <header class="mb-4 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="h3">Your traveller journey</h2>
            <p class="hint">Where every booking stands right now. Open a step to work on it.</p>
        </header>
        <ol class="scroll-thin flex overflow-x-auto pb-1">
            <li v-for="(step, i) in journey" :key="step.key" class="relative min-w-[86px] flex-1 text-center">
                <span v-if="i" class="absolute top-[9px] right-1/2 left-[-50%] h-0.5 bg-g200" />
                <component
                    :is="can(step.page) ? Link : 'span'"
                    :href="can(step.page) ? route(step.route) : undefined"
                    class="relative z-10 block"
                >
                    <span
                        class="mx-auto mb-2 flex size-5 items-center justify-center rounded-full ring-4 ring-card"
                        :class="step.waiting ? 'bg-coral' : 'bg-g500'"
                        ><Icon v-if="!step.waiting" name="check" :size="12" class="text-white"
                    /></span>
                    <span class="block text-[12.5px] font-semibold">{{ step.title }}</span>
                    <span class="hint block" :class="step.waiting && 'font-semibold !text-coral-ink'">{{
                        step.waiting ? `${step.waiting} waiting` : 'All clear'
                    }}</span>
                    <span class="hint block px-1 text-[10.5px]">{{ step.text }}</span>
                </component>
            </li>
        </ol>
    </section>

    <div class="mb-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card card-sm flex items-center gap-4">
            <Ring :value="cards.ai.percent" :size="62" :width="6" suffix="%" label="Handled by AI" />
            <div>
                <p class="sub">Handled by AI</p>
                <p class="text-[21px] leading-tight font-semibold">
                    {{ number(cards.ai.handled) }} <span class="text-[14px] font-normal text-mut">of {{ number(cards.ai.total) }}</span>
                </p>
                <p class="hint">chats the AI replied in</p>
            </div>
        </div>
        <div class="card card-sm flex items-center gap-4">
            <Ring :value="cards.conversion.percent" :size="62" :width="6" suffix="%" label="Enquiries booked" />
            <div>
                <p class="sub">Conversion</p>
                <p class="text-[21px] leading-tight font-semibold">
                    {{ number(cards.conversion.won) }}
                    <span class="text-[14px] font-normal text-mut">of {{ number(cards.conversion.total) }}</span>
                </p>
                <p class="hint">enquiries became bookings</p>
            </div>
        </div>
        <Stat
            label="Average first reply"
            :value="cards.first_reply_minutes === null ? 'No replies yet' : minutes(cards.first_reply_minutes)"
            text="From enquiry to our first answer"
            icon="clock-bolt"
        />
        <Stat
            label="Payments received"
            :value="shortMoney(cards.received.amount)"
            :text="`${plural(cards.received.count, 'payment')} in this period`"
            icon="currency-rupee"
            tone="coral"
            :href="can('payments') ? route('payments.index') : null"
        />
        <Stat
            label="Ad spend"
            :value="shortMoney(spend.ads)"
            :text="spend.per_lead ? `${plural(spend.leads, 'lead')}, ${money(spend.per_lead)} each` : 'No leads from ads yet'"
            icon="speakerphone"
            tone="purple"
            :href="can('marketing') ? route('marketing.index') : null"
        />
        <Stat
            label="Follow-ups this week"
            :value="number(cards.follow_ups.count)"
            :text="
                cards.follow_ups.next
                    ? `${new Date(cards.follow_ups.next.at) < new Date() ? 'Overdue' : 'Next'}: ${cards.follow_ups.next.name}, ${ago(cards.follow_ups.next.at)}`
                    : 'Nothing planned'
            "
            icon="calendar-check"
            tone="blue"
            :href="can('pipeline') ? route('pipeline') : null"
        />
        <Stat
            label="Needs your attention"
            :value="number(cards.attention.total)"
            :text="`${plural(cards.attention.gaps, 'supplier gap')}, ${plural(cards.attention.balances, 'balance')} due`"
            icon="alert-triangle"
            tone="amber"
            :href="can('bookings') ? route('bookings.index') : null"
        />
        <Stat
            label="Average rating"
            :value="cards.rating.average ?? 'None yet'"
            :text="`${plural(cards.rating.reviews, 'review')}, ${plural(cards.rating.referrals, 'referral')}`"
            icon="star"
            :href="can('feedback') ? route('feedback') : null"
        />
    </div>

    <div class="mb-4 grid gap-4 lg:grid-cols-2">
        <section class="card">
            <header class="mb-4 flex items-baseline justify-between">
                <h2 class="h3">AI Call Assist</h2>
                <span class="hint">{{ range.label }}</span>
            </header>
            <dl class="grid grid-cols-3 gap-2 sm:grid-cols-5">
                <div
                    v-for="[label, value] in [
                        ['Total calls', calls.total],
                        ['By AI', calls.ai],
                        ['By your team', calls.human],
                        ['Chasing a reply', calls.chasing],
                        ['After booking', calls.after],
                    ]"
                    :key="label"
                    class="panel !px-2 text-center"
                >
                    <dd class="text-[19px] font-semibold">{{ number(value) }}</dd>
                    <dt class="hint leading-tight">{{ label }}</dt>
                </div>
            </dl>
            <div class="mt-3 flex flex-wrap gap-2">
                <Link v-if="can('calls')" :href="route('calls.index')" class="btn btn-ghost btn-sm flex-1"
                    ><Icon name="messages" :size="14" />Conversations</Link
                >
                <Link v-if="can('reports')" :href="route('reports')" class="btn btn-ghost btn-sm flex-1"
                    ><Icon name="report" :size="14" />Full report</Link
                >
                <Link v-if="can('spend')" :href="route('spend')" class="btn btn-ghost btn-sm flex-1"
                    ><Icon name="coin" :size="14" />What it costs</Link
                >
            </div>
        </section>
        <section class="card">
            <header class="mb-4 flex items-baseline justify-between">
                <h2 class="h3">AI and ad spend</h2>
                <span class="hint">{{ range.label }}</span>
            </header>
            <dl class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                <div
                    v-for="[label, value] in [
                        ['AI cost', money(spend.ai)],
                        ['Ad spend', shortMoney(spend.ads)],
                        ['Total', shortMoney(spend.total)],
                        ['Per booking', spend.per_booking ? shortMoney(spend.per_booking) : 'No bookings'],
                    ]"
                    :key="label"
                    class="panel !px-2 text-center"
                >
                    <dd class="text-[19px] leading-7 font-semibold" :class="value === 'No bookings' && '!text-[13px] text-mut'">
                        {{ value }}
                    </dd>
                    <dt class="hint leading-tight">{{ label }}</dt>
                </div>
            </dl>
            <div class="mt-3 flex flex-wrap gap-2">
                <Link v-if="can('spend')" :href="route('spend')" class="btn btn-soft btn-sm flex-1"
                    ><Icon name="arrow-right" :size="14" />Open AI &amp; Spend</Link
                >
                <Link v-if="can('settings')" :href="route('settings.show', 'ai')" class="btn btn-ghost btn-sm flex-1"
                    ><Icon name="settings" :size="14" />Edit rates</Link
                >
            </div>
        </section>
    </div>

    <div class="mb-4 grid gap-4 lg:grid-cols-[1.25fr_1fr]">
        <ChartCard
            title="Weekly enquiries"
            sub="Last 8 weeks, by the Monday they started"
            :columns="['Week', 'Enquiries']"
            :rows="weekly.map((w) => [shortDate(w.week), w.leads])"
        >
            <Bars
                :rows="weekly.map((w) => ({ label: shortDate(w.week), note: `Week of ${shortDate(w.week)}`, values: { value: w.leads } }))"
                :series="[{ key: 'value', label: 'Enquiries', color: 'var(--s3)' }]"
            />
        </ChartCard>
        <ChartCard
            title="Where enquiries came from"
            :sub="range.label"
            :columns="['Channel', 'Enquiries']"
            :rows="sourceItems.map((s) => [s.label, s.value])"
        >
            <Donut :items="sourceItems" word="enquiries" />
        </ChartCard>
    </div>

    <section v-if="automations.length" class="card mb-4">
        <h2 class="h3 mb-1">What ran by itself this week</h2>
        <ul class="rows">
            <li v-for="run in automations" :key="run.key">
                <span class="flex items-center gap-2.5"><Icon name="bolt" :size="16" class="text-g500" />{{ run.text }}</span
                ><b class="num">{{ plural(run.count, 'time') }}</b>
            </li>
        </ul>
    </section>

    <section class="card card-flush">
        <header class="flex items-center justify-between px-5 py-4">
            <h2 class="h3">Latest enquiries</h2>
            <Link v-if="can('leads')" :href="route('leads.index')" class="link text-[13px]">See all</Link>
        </header>
        <Empty
            v-if="!recent.length"
            icon="user-plus"
            title="No enquiries yet"
            text="They appear here the moment someone writes, calls or fills in your form."
        />
        <div v-else class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Traveller</th>
                        <th scope="col">Channel</th>
                        <th scope="col">Trip</th>
                        <th scope="col">Value</th>
                        <th scope="col">Status</th>
                        <th scope="col">Agent</th>
                        <th scope="col">Came in</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="lead in recent" :key="lead.id">
                        <td>
                            <Link :href="route('leads.show', lead.id)" class="flex items-center gap-3 font-semibold hover:text-brand"
                                ><Avatar :name="lead.name" :size="32" /><span
                                    >{{ lead.name }}<span class="hint block font-normal">{{ lead.source }}</span></span
                                ></Link
                            >
                        </td>
                        <td><ChannelBadge :channel="lead.channel" /></td>
                        <td>
                            {{ lead.destination ?? 'Not known yet'
                            }}<span class="hint block">{{
                                [nights(lead.nights), lead.people && plural(lead.people, 'person', 'people'), shortDate(lead.travel_date)]
                                    .filter(Boolean)
                                    .join(', ')
                            }}</span>
                        </td>
                        <td class="num whitespace-nowrap">{{ lead.value ? money(lead.value) : '' }}</td>
                        <td><StatusBadge :value="lead.status" /></td>
                        <td>{{ lead.agent ?? 'Nobody yet' }}</td>
                        <td class="whitespace-nowrap text-ink3">{{ ago(lead.created_at) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>
