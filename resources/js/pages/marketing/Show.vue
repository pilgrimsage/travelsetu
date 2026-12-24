<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import ChartCard from '@/components/charts/ChartCard.vue';
import HBars from '@/components/charts/HBars.vue';
import Lines from '@/components/charts/Lines.vue';
import AdPreview from '@/components/marketing/AdPreview.vue';
import Badge from '@/components/ui/Badge.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { accountOf, campaignStatus, copyStatus, platforms, taps, times } from '@/lib/campaigns';
import { ask } from '@/lib/confirm';
import { ago, date, money, number, shortDate, shortMoney, today } from '@/lib/format';

const props = defineProps({
    campaign: Object,
    numbers: Object,
    verdict: Object,
    days: Array,
    leads: Array,
    link: String,
    dearLead: Number,
    copies: Array,
    byHand: Array,
    accounts: Array,
    groups: Object,
});
const state = computed(() => campaignStatus[props.campaign.status]);
const facts = computed(() => {
    const n = props.numbers;

    return [
        ['Spent', money(n.spend), props.campaign.status === 'active' ? 'still running' : state.value.label.toLowerCase()],
        [
            'Leads',
            number(n.leads),
            n.cost_per_lead ? `${money(Math.round(n.cost_per_lead))} each` : 'no spend counted',
            n.cost_per_lead > props.dearLead,
        ],
        ['Bookings', number(n.bookings), n.cost_per_booking ? `${money(Math.round(n.cost_per_booking))} each` : 'none yet'],
        ['Revenue', money(n.revenue), n.bookings ? `${money(Math.round(n.revenue / n.bookings))} on average` : 'none yet'],
        [
            'Return on spend',
            times(n.return),
            n.return === null ? '' : n.return >= 1 ? 'earns more than it costs' : 'costs more than it earns',
            n.return !== null && n.return < 1,
        ],
        ['Lead to booking', n.conversion === null ? 'No leads' : `${n.conversion}%`, `${n.bookings} of ${n.leads} booked`],
    ];
});
const steps = computed(() =>
    [
        ['Leads', 'leads'],
        ['Replied', 'replied'],
        ['Quoted', 'quoted'],
        ['Booked', 'bookings'],
    ].map(([label, key]) => ({ label, value: props.numbers[key] })),
);
const audience = computed(() => {
    const a = props.campaign.audience;

    return [
        ['Places', a.locations?.join(', ')],
        ['Age', a.age?.replace('-', ' to ')],
        ['Who', { all: 'Everyone', women: 'Women', men: 'Men' }[a.gender]],
        ['Languages', a.languages?.join(', ')],
        ['Interests', a.interests?.join(', ')],
        ['Only for', a.groups?.map((key) => props.groups[key]).join(', ')],
        ['People like', a.alike?.map((key) => props.groups[key]).join(', ')],
        ['Not shown to', a.without?.map((key) => props.groups[key]).join(', ')],
        ['A tap opens', props.campaign.channels.join() === 'google' ? taps.page.name : taps[props.campaign.creative.tap]?.name],
        ['Search words', props.campaign.creative.keywords?.join(', ')],
        ['Channels', props.campaign.channels.map((c) => platforms[c]?.label).join(', ')],
        [
            'Budget',
            props.campaign.budget
                ? `${money(props.campaign.budget)} ${props.campaign.budget_kind === 'daily' ? 'a day' : 'in total'}`
                : null,
        ],
        [
            'Dates',
            props.campaign.starts_on
                ? `${date(props.campaign.starts_on)}${props.campaign.ends_on ? ` to ${date(props.campaign.ends_on)}` : ', no end date'}`
                : null,
        ],
    ].filter(([, value]) => value);
});
const names = (channels) => channels.map((key) => platforms[key]?.label ?? key).join(', ');
const isFree = (key) => ['whatsapp', 'email'].includes(key);
// An ad account that was connected after this campaign had started.
const postable = computed(() =>
    props.campaign.status === 'active'
        ? props.byHand.filter((key) => props.accounts.some((a) => a.provider === accountOf[key] && a.status !== 'error'))
        : [],
);
const canPractise = computed(() => props.copies.some((copy) => copy.is_practice && copy.status === 'active'));
const isAuto = computed(() => props.copies.length > 0 && !props.byHand.length);
const shared = computed(() => props.campaign.channels.filter(isFree));
const send = (name) => router.post(route(name, props.campaign.id), {}, { preserveScroll: true });
const look = () => router.post(route('marketing.look'), {}, { preserveScroll: true });
const set = (status) => router.post(route('marketing.status', props.campaign.id), { status }, { preserveScroll: true });
async function finish() {
    if (
        await ask('Mark this campaign as finished?', {
            text: props.copies.length ? 'Its ads stop. Its numbers stay.' : 'Its numbers stay. You can start a similar one any time.',
            action: 'Finish it',
        })
    )
        set('completed');
}
async function remove() {
    const text = props.copies.length ? 'Its ads stop. Its leads stay in your list.' : 'Its leads stay in your list.';
    if (await ask(`Remove ${props.campaign.name}?`, { text, action: 'Remove', danger: true }))
        router.delete(route('marketing.destroy', props.campaign.id));
}
const box = reactive({ spend: false });
const spend = useForm({ date: today(), spend: '', impressions: '', clicks: '' });
const saveSpend = () =>
    spend.post(route('marketing.stats', props.campaign.id), {
        preserveScroll: true,
        onSuccess: () => ((box.spend = false), spend.reset()),
    });
</script>

<template>
    <PageHead :title="campaign.name" :back="{ href: route('marketing.index'), label: 'Marketing' }">
        <template #sub
            ><span class="flex flex-wrap items-center gap-2"
                ><span class="badge" :class="`tone-${state.tone}`">{{ state.label }}</span
                ><span class="inline-flex items-center gap-1.5"
                    ><Icon :name="platforms[campaign.platform]?.icon ?? 'speakerphone'" :size="15" />{{
                        platforms[campaign.platform]?.label
                    }}, {{ campaign.type }}</span
                ><span v-if="campaign.paused_reason" class="text-amber">{{ campaign.paused_reason }}</span></span
            ></template
        >
        <button v-if="can('marketing', CHECK) && campaign.status === 'active'" type="button" class="btn btn-ghost" @click="set('paused')">
            <Icon name="player-pause" />Pause
        </button>
        <button
            v-if="can('marketing', CHECK) && ['paused', 'draft'].includes(campaign.status)"
            type="button"
            class="btn btn-solid"
            @click="set('active')"
        >
            <Icon name="player-play" />{{ campaign.status === 'draft' ? 'Start' : 'Resume' }}
        </button>
        <Link v-if="can('marketing', MAKE)" :href="route('marketing.edit', campaign.id)" class="btn btn-ghost"
            ><Icon name="pencil" />Edit</Link
        >
        <Menu v-if="can('marketing', MAKE)" width="210px"
            ><Link :href="route('marketing.create', { like: campaign.id })" class="item"><Icon name="copy" />Make a similar one</Link
            ><template v-if="can('marketing', CHECK)"
                ><button v-if="campaign.status !== 'completed'" type="button" class="item" @click="finish">
                    <Icon name="flag" />Mark as finished
                </button>
                <hr />
                <button type="button" class="item danger" @click="remove"><Icon name="trash" />Remove</button></template
            ></Menu
        >
        <Link v-if="can('leads')" :href="route('leads.index', { campaign: campaign.id })" class="btn btn-cta"
            ><Icon name="users" />Open its leads</Link
        >
    </PageHead>

    <section class="card mb-4 grid grid-cols-2 gap-x-6 gap-y-4 md:grid-cols-3 xl:grid-cols-6">
        <div v-for="[label, value, text, bad] in facts" :key="label">
            <p class="eyebrow">{{ label }}</p>
            <p class="num text-[21px] font-semibold" :class="bad && 'text-red'">{{ value }}</p>
            <p class="hint">{{ text }}</p>
        </div>
    </section>

    <section v-if="copies.length || byHand.length" class="card mb-4">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="h3">Where it runs</h2>
            <span v-if="can('marketing', MAKE)" class="flex flex-wrap gap-2">
                <button v-if="canPractise" type="button" class="btn btn-soft btn-sm" @click="send('marketing.practice-lead')">
                    <Icon name="user-plus" :size="14" />Send a practice lead</button
                ><button v-if="copies.length" type="button" class="btn btn-ghost btn-sm" @click="look">
                    <Icon name="refresh" :size="14" />Look now
                </button>
            </span>
        </header>
        <ul class="rows mt-2 text-[13px]">
            <li v-for="copy in copies" :key="copy.id" class="!items-start">
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-2">
                        <b>{{ copy.name }}</b><Badge :tone="copyStatus[copy.status].tone" :icon="copyStatus[copy.status].icon">{{
                            copyStatus[copy.status].label
                        }}</Badge
                        ><Badge v-if="copy.is_practice" tone="amber">Practice</Badge>
                    </p>
                    <p v-if="copy.note" class="mt-1" :class="copyStatus[copy.status].tone === 'red' ? 'text-red' : 'text-ink2'">
                        {{ copy.note }}
                    </p>
                    <p v-for="remark in copy.remarks" :key="remark" class="mt-1 text-ink2">{{ remark }}</p>
                    <p class="hint mt-1">
                        {{
                            [
                                copy.budget_daily ? `${money(copy.budget_daily)} a day` : '',
                                copy.budget_total ? `${money(copy.budget_total)} in total` : '',
                                copy.is_connected
                                    ? copy.seen_at
                                        ? `last look ${ago(copy.seen_at)}`
                                        : ''
                                    : 'this ad account is not connected any more',
                            ]
                                .filter(Boolean)
                                .join(', ')
                        }}
                    </p>
                </div>
                <span class="flex shrink-0 flex-wrap justify-end gap-2">
                    <button
                        v-if="copy.status === 'failed' && campaign.status !== 'draft' && copy.is_connected && can('marketing', CHECK)"
                        type="button"
                        class="btn btn-solid btn-sm"
                        @click="campaign.status === 'active' ? send('marketing.post') : set('active')"
                    >
                        Try again</button
                    ><a v-if="copy.link" :href="copy.link" target="_blank" rel="noopener" class="btn btn-ghost btn-sm"
                        >{{ copy.manager }}<Icon name="external-link" :size="13"
                    /></a>
                </span>
            </li>
            <li v-if="byHand.length" class="!items-start">
                <div class="min-w-0 flex-1">
                    <p class="flex flex-wrap items-center gap-2">
                        <b>{{ names(byHand) }}</b><Badge>You look after this one</Badge>
                    </p>
                    <p class="mt-1 text-ink2">
                        Make the same ad there and use the link below as its address. Type in what it costs. When you pause it here, pause
                        it there too.
                    </p>
                </div>
                <button
                    v-if="postable.length && can('marketing', CHECK)"
                    type="button"
                    class="btn btn-solid btn-sm shrink-0"
                    @click="send('marketing.post')"
                >
                    Post it from here
                </button>
            </li>
        </ul>
        <p v-if="shared.length" class="hint mt-2 border-t border-line pt-3">On {{ names(shared) }}, share the link below yourself.</p>
    </section>

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
        <div class="flex min-w-0 flex-col gap-4">
            <ChartCard
                title="What this campaign produced"
                sub="Every step is counted from the leads themselves."
                :columns="['Step', 'People']"
                :rows="steps.map((s) => [s.label, s.value])"
                ><HBars :items="steps" color="var(--s3)" />
                <p v-if="numbers.cost_per_lead" class="hint mt-3 border-t border-line pt-3">
                    {{ money(Math.round(numbers.cost_per_lead)) }} brought one lead.{{
                        numbers.cost_per_booking
                            ? ` ${money(Math.round(numbers.cost_per_booking))} brought one booking.`
                            : ' No booking yet.'
                    }}
                </p></ChartCard
            >
            <ChartCard
                title="Spend each day"
                :columns="['Day', 'Spent', 'Seen', 'Clicks']"
                :rows="[...days].reverse().map((d) => [date(d.date), money(d.spend), number(d.impressions), number(d.clicks)])"
                ><template v-if="can('marketing', MAKE) && !isAuto" #actions
                    ><button type="button" class="btn btn-soft btn-sm" @click="box.spend = true">
                        <Icon name="plus" :size="14" />Add spend
                    </button></template
                ><Lines
                    v-if="days.length > 1"
                    :rows="days.map((d) => ({ label: shortDate(d.date), values: { spend: d.spend } }))"
                    :series="[{ key: 'spend', label: 'Spent', color: 'var(--s1)' }]"
                    :format="money"
                    :axis="shortMoney" /><Empty
                    v-else
                    small
                    icon="coin"
                    title="No daily spend yet"
                    :text="
                        isAuto
                            ? 'What the ad costs comes in by itself, twice an hour.'
                            : 'Type in what you spent, or connect the ad account in Settings.'
                    "
            /></ChartCard>
            <section class="card card-flush">
                <header class="flex items-center justify-between px-5 pt-4 pb-3">
                    <h2 class="h3">Leads from this campaign</h2>
                    <span class="hint">{{ number(numbers.leads) }} so far</span>
                </header>
                <Empty
                    v-if="!leads.length"
                    icon="users"
                    title="No lead yet"
                    text="A lead lands here when someone answers the ad or uses its link, or when you pick this campaign on a lead."
                />
                <div v-else class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Traveller</th>
                                <th>Place</th>
                                <th>Status</th>
                                <th>Agent</th>
                                <th class="right">Value</th>
                                <th>Came in</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="l in leads" :key="l.id">
                                <td>
                                    <Link v-if="can('leads')" :href="route('leads.show', l.id)" class="row-link font-semibold">{{
                                        l.name
                                    }}</Link><b v-else>{{ l.name }}</b
                                    ><span class="hint block">{{ l.ref }}</span>
                                </td>
                                <td>{{ l.destination ?? 'Not known' }}</td>
                                <td>
                                    <StatusBadge set="leadStatus" :value="l.status" /><span v-if="l.lost_reason" class="hint block">{{
                                        l.lost_reason
                                    }}</span>
                                </td>
                                <td>{{ l.agent }}</td>
                                <td class="right num font-semibold">{{ l.value ? money(l.value) : '' }}</td>
                                <td>{{ ago(l.created_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <aside class="flex flex-col gap-4">
            <section class="card">
                <header class="mb-1.5 flex items-center justify-between">
                    <h2 class="h3">What to do next</h2>
                    <span class="badge" :class="`tone-${verdict.tone}`">{{ verdict.label }}</span>
                </header>
                <p class="text-[13px] text-ink2">{{ verdict.text }}</p>
                <Link :href="route('marketing.index')" class="btn btn-ghost btn-sm mt-3 w-full"
                    ><Icon name="chart-bar" :size="14" />Compare with the others</Link
                >
            </section>
            <section class="card">
                <h2 class="h3 mb-1">The link for this ad</h2>
                <p class="hint mb-2.5">Anyone who fills the form here is counted for this campaign.</p>
                <p class="truncate rounded-lg bg-soft px-3 py-2 text-[12px]">{{ link }}</p>
                <CopyButton :text="link" class="btn btn-ghost btn-sm mt-2 w-full" message="The link is copied.">Copy the link</CopyButton>
            </section>
            <AdPreview :creative="campaign.creative" :photo="campaign.photo_url" :channels="campaign.channels" />
            <section class="card">
                <h2 class="h3 mb-1">Who it is for</h2>
                <ul class="rows text-[12.5px]">
                    <li v-for="[label, value] in audience" :key="label">
                        <span class="text-ink3">{{ label }}</span><b class="text-right font-medium">{{ value }}</b>
                    </li>
                </ul>
                <div v-if="campaign.creative.tags?.length" class="mt-2.5 flex flex-wrap gap-1">
                    <span v-for="t in campaign.creative.tags" :key="t" class="badge tone-gray">{{ t }}</span>
                </div>
            </section>
        </aside>
    </div>

    <Modal
        v-model:open="box.spend"
        title="Add a day of spend"
        sub="Read it from your ad account. Typing a day again replaces it."
        width="440px"
        ><form id="spend" class="grid grid-cols-2 gap-4" @submit.prevent="saveSpend">
            <Field v-slot="{ id }" label="Day" :error="spend.errors.date"
                ><input :id="id" v-model="spend.date" type="date" :max="today()" class="input" required /></Field
            ><Field v-slot="{ id }" label="Spent" :error="spend.errors.spend"
                ><input :id="id" v-model="spend.spend" type="number" min="0" step="any" class="input" required /></Field
            ><Field v-slot="{ id }" label="Times seen" optional
                ><input :id="id" v-model="spend.impressions" type="number" min="0" class="input" /></Field
            ><Field v-slot="{ id }" label="Clicks" optional
                ><input :id="id" v-model="spend.clicks" type="number" min="0" class="input"
            /></Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="box.spend = false">Cancel</button
            ><button form="spend" class="btn btn-cta" :disabled="spend.processing">Save</button></template
        ></Modal
    >
</template>
