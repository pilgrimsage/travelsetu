<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import OfferBox from '@/components/customers/OfferBox.vue';
import Avatar from '@/components/ui/Avatar.vue';
import DateRange from '@/components/ui/DateRange.vue';
import Empty from '@/components/ui/Empty.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Pager from '@/components/ui/Pager.vue';
import PlanLock from '@/components/ui/PlanLock.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import Stat from '@/components/ui/Stat.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { allows, can, CHECK, MAKE } from '@/lib/access';
import { approvals, whenText } from '@/lib/aftersales';
import { ago, daysUntil, money, number, plural } from '@/lib/format';
import { setQuery, withQuery } from '@/lib/query';
import { channels } from '@/lib/words';

const props = defineProps({
    tab: String,
    segment: String,
    q: String,
    range: Object,
    segments: Array,
    everyone: Number,
    booked: Number,
    rules: Array,
    people: Object,
});
const maker = can('aftersales', MAKE) && allows('aftersales');
const checker = can('aftersales', CHECK) && allows('aftersales');
const count = (key) => props.segments.find((s) => s.key === key)?.count ?? 0;
const auto = computed(() => props.rules.filter((r) => r.type === 'auto'));
const once = computed(() => props.rules.filter((r) => r.type === 'once'));
const shown = computed(() => (props.tab === 'auto' ? auto.value : once.value));
const tabs = computed(() => ({
    people: ['People', 'users', props.everyone],
    auto: ['Runs by itself', 'bolt', `${auto.value.filter((r) => r.enabled).length} of ${auto.value.length}`],
    once: ['One time', 'send', once.value.length],
}));
const now = computed(() => props.segments.find((s) => s.key === props.segment));
const flip = (rule) => router.post(route('aftersales.toggle', rule.id), {}, { preserveScroll: true });
const offering = ref(false);
const picked = ref(null);
const offer = (person) => ((picked.value = person), (offering.value = true));
const state = (rule) => (rule.completed_at ? ['Sent', 'gray'] : rule.enabled ? ['Scheduled', 'green'] : ['Draft', 'amber']);
</script>

<template>
    <PageHead title="After-sales" sub="Everyone who has already travelled. Set it once and TravelSetu keeps in touch for you.">
        <template v-if="maker"
            ><Link :href="route('aftersales.create', { type: 'once' })" class="btn btn-ghost"><Icon name="send" />One message</Link
            ><Link :href="route('aftersales.create')" class="btn btn-cta"><Icon name="bolt" />New automation</Link></template
        >
    </PageHead>
    <PlanLock
        v-if="!allows('aftersales')"
        title="After-sales messages are not part of your plan"
        text="You can still see who travelled with you. With a bigger plan, TravelSetu writes to them on the right day."
    />
    <div class="mb-4 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
        <Stat
            label="Just back"
            :value="number(count('just_back'))"
            text="thank them within two days"
            icon="plane"
            tone="green"
            :href="withQuery({ segment: 'just_back', tab: null })"
            :active="segment === 'just_back'"
        />
        <Stat
            label="Reviews missing"
            :value="number(count('review_pending'))"
            text="ask in the first weeks"
            icon="star"
            tone="amber"
            :href="withQuery({ segment: 'review_pending', tab: null })"
            :active="segment === 'review_pending'"
        />
        <Stat
            label="Gone quiet"
            :value="number(count('quiet_12') + count('quiet_18'))"
            text="a year or more"
            icon="clock"
            tone="coral"
            :href="withQuery({ segment: 'quiet_12', tab: null })"
            :active="['quiet_12', 'quiet_18'].includes(segment)"
        />
        <Stat label="Bookings from after-sales" :value="number(booked)" text="won without buying a lead" icon="briefcase" tone="purple" />
    </div>
    <div class="mb-3 flex flex-wrap items-center gap-2">
        <nav class="seg" aria-label="Show">
            <button
                v-for="([label, icon, n], key) in tabs"
                :key="key"
                type="button"
                :class="{ on: tab === key }"
                @click="setQuery({ tab: key === 'people' ? null : key, segment: null, q: null, range: null })"
            >
                <Icon :name="icon" :size="15" />{{ label }}<span class="num text-mut">{{ n }}</span>
            </button>
        </nav>
        <template v-if="tab === 'people'"
            ><DateRange
                class="sm:ml-auto"
                :range="range"
                :options="{ all: 'All dates', month: 'This month', last_90: '90 days', year: 'This year' }" /><SearchBox
                class="w-full sm:w-52"
                placeholder="Name or place"
                :value="q"
                @search="(q) => setQuery({ q })"
        /></template>
    </div>

    <template v-if="tab === 'people'">
        <div class="mb-4 flex flex-wrap gap-1.5" role="group" aria-label="Groups">
            <button type="button" class="chip" :class="{ on: !segment }" @click="setQuery({ segment: null })">
                Everyone back home<span class="num opacity-60">{{ everyone }}</span></button
            ><button
                v-for="s in segments"
                :key="s.key"
                type="button"
                class="chip"
                :class="{ on: segment === s.key }"
                :title="s.why"
                @click="setQuery({ segment: segment === s.key ? null : s.key })"
            >
                <Icon :name="s.icon" :size="14" />{{ s.name }}<span class="num opacity-60">{{ s.count }}</span>
            </button>
        </div>
        <section class="card card-flush">
            <header v-if="now" class="px-5 pt-4 pb-3">
                <h2 class="h3">{{ now.name }}</h2>
                <p class="hint">{{ now.why }}</p>
            </header>
            <Empty v-if="!people.data.length" icon="heart" title="Nobody here" text="Try another group or date." />
            <div v-else class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th>Last trip</th>
                            <th>Messages they get</th>
                            <th>Review</th>
                            <th>Next occasion</th>
                            <th class="right">Lifetime value</th>
                            <th v-if="maker" class="stay"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="p in people.data" :key="p.id">
                            <td>
                                <div class="flex items-center gap-3">
                                    <Avatar :name="p.name" :size="34" />
                                    <div class="min-w-0">
                                        <Link
                                            v-if="can('customers')"
                                            :href="route('customers.show', p.id)"
                                            class="font-semibold hover:underline"
                                            >{{ p.name }}</Link><b v-else class="font-semibold">{{ p.name }}</b
                                        ><span class="hint block truncate">{{ p.phone ?? p.email }}</span>
                                    </div>
                                </div>
                            </td>
                            <td>
                                {{ p.last_destination
                                }}<span class="hint block whitespace-nowrap" :class="daysUntil(p.back_on) >= -7 && '!text-brand'"
                                    >back {{ ago(p.back_on) }}</span
                                >
                            </td>
                            <td>
                                <span v-if="p.paused" class="badge tone-red" :title="p.pause_reason"
                                    ><Icon name="player-pause" :size="12" />No offers</span
                                ><span v-else-if="p.rules.length" class="flex max-w-60 flex-wrap gap-1"
                                    ><Link
                                        v-for="r in p.rules"
                                        :key="r.id"
                                        :href="route('aftersales.show', r.id)"
                                        class="badge"
                                        :class="r.type === 'auto' ? 'tone-green' : 'tone-gray'"
                                        >{{ r.name }}</Link
                                    ></span
                                ><span v-else class="text-mut">None</span>
                            </td>
                            <td>
                                <span class="badge" :class="p.reviewed ? 'tone-green' : 'tone-amber'">{{
                                    p.reviewed ? 'Given' : 'Missing'
                                }}</span>
                            </td>
                            <td>
                                <span
                                    v-if="p.occasion"
                                    class="badge whitespace-nowrap"
                                    :class="p.occasion.days <= 7 ? 'tone-coral' : 'tone-gray'"
                                    ><Icon :name="p.occasion.kind === 'Birthday' ? 'cake' : 'heart'" :size="12" />{{
                                        p.occasion.days === 0
                                            ? `${p.occasion.kind} today`
                                            : `${p.occasion.kind} in ${plural(p.occasion.days, 'day')}`
                                    }}</span
                                >
                            </td>
                            <td class="right num font-semibold">{{ money(p.spent) }}</td>
                            <td v-if="maker" class="stay">
                                <button
                                    v-if="can('customers', MAKE)"
                                    type="button"
                                    class="btn btn-ghost btn-sm"
                                    :aria-label="`Write to ${p.name}`"
                                    @click="offer(p)"
                                >
                                    <Icon name="send" :size="14" /><span class="max-sm:sr-only">Write</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pager :page="people" word="people" />
        </section>
    </template>

    <template v-else>
        <section v-if="!shown.length" class="card">
            <Empty icon="send" title="Nothing here yet" text="Pick a group, write one message and choose the day."
                ><Link v-if="maker" :href="route('aftersales.create', { type: tab })" class="btn btn-cta btn-sm">Write one</Link></Empty
            >
        </section>
        <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
            <article
                v-for="rule in shown"
                :key="rule.id"
                class="card relative flex flex-col gap-3"
                :class="rule.enabled && !rule.completed_at && 'ring-1 ring-g300'"
            >
                <header class="flex items-start gap-3">
                    <div class="min-w-0 flex-1">
                        <h2 class="text-[14.5px] font-semibold">
                            <Link :href="route('aftersales.show', rule.id)" class="after:absolute after:inset-0">{{ rule.name }}</Link>
                        </h2>
                        <p class="hint flex items-center gap-1"><Icon name="clock" :size="13" />{{ whenText(rule.trigger) }}</p>
                    </div>
                    <Toggle
                        v-if="rule.type === 'auto' && checker"
                        class="relative z-10"
                        bare
                        :label="`${rule.name} is on`"
                        :model-value="rule.enabled"
                        @update:model-value="flip(rule)"
                    /><span
                        v-else
                        class="badge"
                        :class="rule.type === 'auto' ? (rule.enabled ? 'tone-green' : 'tone-gray') : `tone-${state(rule)[1]}`"
                        >{{ rule.type === 'auto' ? (rule.enabled ? 'On' : 'Off') : state(rule)[0] }}</span
                    >
                </header>
                <p class="line-clamp-3 flex-1 text-[13px] text-ink2">{{ rule.message }}</p>
                <footer class="flex flex-wrap items-center gap-1.5">
                    <span class="badge tone-gray"
                        ><Icon :name="channels[rule.channel].icon" :size="12" />{{ channels[rule.channel].label }}</span
                    ><span class="badge tone-gray"><Icon name="users" :size="12" />{{ rule.segment_name }}, {{ rule.people }}</span
                    ><span v-if="rule.approval.state !== 'approved'" class="badge" :class="`tone-${approvals[rule.approval.state].tone}`">{{
                        approvals[rule.approval.state].label
                    }}</span
                    ><span v-if="rule.results.sent" class="hint ml-auto"
                        ><b class="num text-ink">{{ rule.results.sent }}</b> sent,
                        <b class="num text-ink">{{ rule.results.booked }}</b> booked</span
                    >
                </footer>
            </article>
        </div>
    </template>
    <OfferBox v-model:open="offering" :customer="picked" />
</template>
