<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Bar from '@/components/ui/Bar.vue';
import DateRange from '@/components/ui/DateRange.vue';
import Empty from '@/components/ui/Empty.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Stat from '@/components/ui/Stat.vue';
import { can } from '@/lib/access';
import { platforms } from '@/lib/campaigns';
import { money, number, plural } from '@/lib/format';

const props = defineProps({ range: Object, sheet: Object, month: Object, work: Array });
const icons = {
    chat: ['message', 'green'],
    summary: ['file-text', 'purple'],
    voice: ['phone-call', 'blue'],
    whatsapp: ['brand-whatsapp', 'green'],
};
const whole = (value) => money(Math.round(value));
const units = (s) =>
    plural(Math.round(s.units * 10) / 10, s.unit, s.unit === 'reply' ? 'replies' : s.unit === 'summary' ? 'summaries' : undefined);
const service = (key) => props.sheet.services.find((s) => s.key === key) ?? { units: 0, cost: 0 };
const used = computed(() => (props.month.budget ? Math.round((props.month.cost / props.month.budget) * 100) : null));
const work = computed(() =>
    [
        {
            title: 'Answer every enquiry',
            text: `Writes a reply the moment a message lands. ${plural(props.sheet.work.ai_messages, 'message')} sent by AI`,
            cost: service('chat').cost,
            icon: 'message',
            page: 'inbox',
            href: 'inbox',
        },
        {
            title: 'Sum up calls and chats',
            text: `Mood, wish and objection after each talk. ${plural(service('summary').units, 'summary', 'summaries')}`,
            cost: service('summary').cost,
            icon: 'file-text',
            page: 'calls',
            href: 'calls.index',
        },
        {
            title: 'Call leads who go quiet',
            text: `After the reminders got no answer. ${plural(Math.round(service('voice').units), 'minute')} on the phone`,
            cost: service('voice').cost,
            icon: 'phone-call',
            page: 'calls',
            href: 'calls.index',
        },
        {
            title: 'Write first on WhatsApp',
            text: `Template messages outside the 24-hour window. ${plural(service('whatsapp').units, 'message')}`,
            cost: service('whatsapp').cost,
            icon: 'brand-whatsapp',
            page: 'aftersales',
            href: 'aftersales.index',
        },
        {
            title: 'Send reminders and wishes',
            text: `Follow-ups, appointments, birthdays. ${plural(props.sheet.work.reminders, 'message')}`,
            cost: 0,
            icon: 'bell-ringing',
            page: 'pipeline',
            href: 'pipeline',
        },
    ].filter((row) => can(row.page)),
);
</script>

<template>
    <PageHead title="AI & Spend" sub="What your AI and your ads cost, and what they brought back."
        ><Link v-if="can('settings')" :href="route('settings.show', 'ai')" class="btn btn-ghost"
            ><Icon name="settings" />Change the rates</Link
        ></PageHead
    >
    <DateRange
        class="mb-3"
        :range="range"
        :options="{ month: 'This month', last_30: '30 days', last_90: '90 days', year: 'This year', all: 'All time' }"
    />
    <div class="mb-4 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
        <Stat
            label="AI"
            :value="whole(sheet.ai_total)"
            :text="used === null ? `${sheet.services.length} services` : `${used}% of this month's budget`"
            icon="sparkles"
            :tone="used >= 100 ? 'red' : 'purple'"
        />
        <Stat
            label="Ads"
            :value="whole(sheet.ads_total)"
            :text="`${plural(sheet.active_campaigns, 'campaign')} running`"
            icon="speakerphone"
            tone="blue"
        />
        <Stat label="Together" :value="whole(sheet.total)" :text="range.label" icon="coin" tone="amber" />
        <Stat
            label="Cost of one booking"
            :value="sheet.cost_per_booking ? whole(sheet.cost_per_booking) : 'No booking yet'"
            :text="`${plural(sheet.bookings, 'booking')} from ads`"
            icon="target"
            tone="green"
        />
    </div>
    <p
        v-if="used >= 80"
        class="mb-4 flex items-start gap-2.5 rounded-2xl px-4 py-3 text-[13px]"
        :class="used >= 100 ? 'tone-red' : 'tone-amber'"
    >
        <Icon name="alert-triangle" class="mt-0.5 shrink-0" />{{
            used >= 100
                ? 'AI has used this month’s budget. It writes no more messages by itself until next month, or until you raise the budget.'
                : `AI has used ${used}% of this month’s budget of ${money(month.budget)}.`
        }}
    </p>

    <div class="grid items-start gap-4 lg:grid-cols-2">
        <section class="card">
            <header class="mb-1 flex items-baseline justify-between">
                <h2 class="h3">AI, service by service</h2>
                <span class="num text-[13px] text-ink3">{{ whole(sheet.ai_total) }}</span>
            </header>
            <ul class="rows">
                <li v-for="s in sheet.services" :key="s.key" class="!items-start">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-xl" :class="`tone-${icons[s.key]?.[1] ?? 'gray'}`"
                        ><Icon :name="icons[s.key]?.[0] ?? 'sparkles'" :size="17"
                    /></span>
                    <div class="min-w-0 flex-1">
                        <p class="flex items-baseline justify-between gap-3">
                            <b class="text-[13.5px] font-semibold">{{ s.label }}</b><b class="num text-[13.5px] font-semibold">{{
                                whole(s.cost)
                            }}</b>
                        </p>
                        <p class="hint flex justify-between gap-3">
                            <span
                                >{{ s.vendor === 'sandbox' ? 'Try-out' : `${s.vendor}, ${s.model}` }}, {{ money(s.rate) }} per
                                {{ s.unit }}</span
                            ><span class="num whitespace-nowrap">{{ units(s) }}</span>
                        </p>
                        <Bar
                            class="mt-2"
                            :value="sheet.ai_total ? (s.cost / sheet.ai_total) * 100 : 0"
                            color="var(--s1)"
                            :label="`${s.label}, share of the AI cost`"
                        />
                    </div>
                </li>
            </ul>
            <p class="hint mt-2">Your rate times the real use. Change a rate in Settings and new use follows it.</p>
        </section>
        <section class="card">
            <header class="mb-1 flex items-baseline justify-between">
                <h2 class="h3">Ads, campaign by campaign</h2>
                <span class="num text-[13px] text-ink3">{{ whole(sheet.ads_total) }}</span>
            </header>
            <Empty
                v-if="!sheet.ads.length"
                small
                icon="speakerphone"
                title="No ads in this period"
                text="Spend shows up here once a campaign runs."
            />
            <ul v-else class="rows">
                <li v-for="ad in sheet.ads" :key="ad.id" class="!items-start">
                    <span class="tone-blue flex size-9 shrink-0 items-center justify-center rounded-xl"
                        ><Icon :name="platforms[ad.platform]?.icon ?? 'speakerphone'" :size="17"
                    /></span>
                    <div class="min-w-0 flex-1">
                        <p class="flex items-baseline justify-between gap-3">
                            <Link
                                v-if="can('marketing')"
                                :href="route('marketing.show', ad.id)"
                                class="truncate text-[13.5px] font-semibold hover:underline"
                                >{{ ad.name }}</Link><b v-else class="truncate text-[13.5px] font-semibold">{{ ad.name }}</b
                            ><b class="num text-[13.5px] font-semibold">{{ whole(ad.spend) }}</b>
                        </p>
                        <p class="hint flex justify-between gap-3">
                            <span>{{ plural(ad.leads, 'lead') }}, {{ number(ad.bookings) }} booked</span
                            ><span class="num whitespace-nowrap">{{
                                ad.cost_per_booking
                                    ? `${whole(ad.cost_per_booking)} a booking`
                                    : ad.cost_per_lead
                                      ? `${whole(ad.cost_per_lead)} a lead`
                                      : 'no leads yet'
                            }}</span>
                        </p>
                        <Bar
                            class="mt-2"
                            :value="sheet.ads_total ? (ad.spend / sheet.ads_total) * 100 : 0"
                            color="var(--s2)"
                            :label="`${ad.name}, share of the ad spend`"
                        />
                    </div>
                </li>
            </ul>
            <Link v-if="can('marketing')" :href="route('marketing.index')" class="btn btn-ghost btn-sm mt-3 w-full"
                >Open Marketing<Icon name="arrow-right" :size="14"
            /></Link>
        </section>
    </div>

    <section class="card mt-4">
        <h2 class="h3 mb-1">What the AI is doing for you</h2>
        <ul class="rows">
            <li v-for="row in work" :key="row.title" class="!p-0">
                <Link :href="route(row.href)" class="flex w-full items-center gap-3 py-3 hover:opacity-80"
                    ><span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-g50 text-brand"
                        ><Icon :name="row.icon" :size="17" /></span
                    ><span class="min-w-0 flex-1"
                        ><b class="block text-[13.5px] font-semibold">{{ row.title }}</b
                        ><span class="hint block">{{ row.text }}</span></span
                    ><span class="badge tone-gray num">{{ row.cost ? whole(row.cost) : 'free' }}</span></Link
                >
            </li>
        </ul>
        <div v-if="props.work.length" class="mt-3 border-t border-line pt-3">
            <p class="eyebrow mb-1.5">Rules that ran this week</p>
            <p v-for="rule in props.work" :key="rule.key" class="flex justify-between gap-3 py-0.5 text-[13px]">
                <span class="text-ink2">{{ rule.text }}</span><b class="num">{{ plural(rule.count, 'time') }}</b>
            </p>
        </div>
    </section>
</template>
