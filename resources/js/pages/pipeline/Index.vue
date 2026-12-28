<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import ConfirmBooking from '@/components/bookings/ConfirmBooking.vue';
import Bubble from '@/components/chat/Bubble.vue';
import LostBox from '@/components/leads/LostBox.vue';
import RecordPayment from '@/components/payments/RecordPayment.vue';
import Avatar from '@/components/ui/Avatar.vue';
import ChannelBadge from '@/components/ui/ChannelBadge.vue';
import DateRange from '@/components/ui/DateRange.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Pager from '@/components/ui/Pager.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { ago, date, daysUntil, money, nights, people, plural, symbol } from '@/lib/format';
import { setQuery } from '@/lib/query';
import { channels, pipelineStage } from '@/lib/words';

const props = defineProps({ range: Object, q: String, stage: String, counts_by_stage: Object, leads: Object, detail: Object });
const icons = { new: 'user-plus', engaged: 'sparkles', quoted: 'file-text', confirmed: 'circle-check', paid: 'receipt', lost: 'circle-x' };
const count = (key) => Number(props.counts_by_stage[key] ?? 0);
const total = computed(() =>
    Object.keys(pipelineStage)
        .filter((key) => key !== 'lost')
        .reduce((sum, key) => sum + count(key), 0),
);
const tabs = computed(() => [
    ['all', 'All', 'layout-grid', total.value],
    ...Object.entries(pipelineStage).map(([key, stage]) => [key, stage.label, icons[key], count(key)]),
]);
const filtered = computed(() => props.q || props.range.key !== 'all');

/* The drawer with one deal */
const open = computed({
    get: () => props.detail !== null,
    set: (value) => value || setQuery({ lead: null }, { only: ['detail'], replace: true }),
});
const show = (id) => setQuery({ lead: id }, { only: ['detail'], replace: false });
const box = reactive({ confirm: false, record: false, lost: false, quote: false });
const quote = useForm({ stage: 'quoted', amount: '' });
const loading = ref(false);
const order = ['new', 'engaged', 'quoted', 'confirmed', 'paid'];

/** Each stage has its own proof: a quote, a yes, or money in the bank. */
function move(to) {
    const { proposal, invoice, pipeline } = props.detail;
    if (to === pipeline) return;
    if (to === 'engaged')
        return router.post(
            route('pipeline.move', props.detail.lead.id),
            { stage: 'engaged' },
            { preserveScroll: true, onStart: () => (loading.value = true), onFinish: () => (loading.value = false) },
        );
    if (to === 'quoted') return (Object.assign(quote, { amount: props.detail.lead.value ?? '' }), (box.quote = true));
    if (to === 'confirmed' && proposal) return (box.confirm = true);
    if (to === 'paid') return invoice ? (box.record = true) : (box.confirm = true);
}
const allowed = (to) => {
    const { pipeline, invoice, lead } = props.detail;
    if (!can('pipeline', MAKE) || pipeline === 'paid') return false;
    if (to === 'new') return false;
    if (to === 'paid') return Boolean(invoice) && can('payments', CHECK);
    if (to === 'confirmed') return pipeline !== 'confirmed' && can('leads', MAKE);

    return !lead.trip;
};
const saveQuote = () =>
    quote.post(route('pipeline.move', props.detail.lead.id), { preserveScroll: true, onSuccess: () => (box.quote = false) });
</script>

<template>
    <PageHead title="Pipeline" sub="Every open enquiry, who looks after it, and who needs a call next.">
        <DateRange :range="range" :options="{ all: 'Any travel date', week: 'Week', month: 'Month', quarter: 'Quarter' }" />
    </PageHead>

    <div class="mb-3 flex flex-wrap items-center gap-2 rounded-2xl bg-card p-2 shadow-sm">
        <div class="scroll-thin flex max-w-full gap-1 overflow-x-auto" role="tablist" aria-label="Stage">
            <button
                v-for="[key, label, icon, number] in tabs"
                :key="key"
                type="button"
                role="tab"
                class="tab-pill"
                :class="{ on: stage === key }"
                :aria-selected="stage === key"
                @click="setQuery({ stage: key === 'all' ? null : key })"
            >
                <Icon :name="icon" :size="16" />{{ label }}<span class="num opacity-65">{{ number }}</span>
            </button>
        </div>
        <SearchBox
            class="min-w-[180px] flex-1"
            placeholder="Search name or place"
            :value="q ?? ''"
            @search="(q) => setQuery({ q: q || null })"
        />
    </div>

    <section class="card card-flush">
        <Empty
            v-if="!leads.data.length"
            icon="layout-kanban"
            :title="q ? `No one matches “${q}”` : 'Nobody is at this stage'"
            :text="filtered ? 'Try other dates or clear the search.' : 'New enquiries land here on their own.'"
        />
        <div v-else class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Traveller</th>
                        <th>Source</th>
                        <th>Stage</th>
                        <th>Travel date</th>
                        <th class="right">Value</th>
                        <th>Last message</th>
                        <th>Next step</th>
                        <th>Quote valid until</th>
                        <th>Owner</th>
                        <th class="stay"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="lead in leads.data" :key="lead.id" class="row-link" @click="show(lead.id)">
                        <td>
                            <div class="flex min-w-[190px] items-center gap-3">
                                <Avatar :name="lead.name" :size="38" />
                                <div>
                                    <button type="button" class="text-left font-semibold hover:text-brand" @click.stop="show(lead.id)">
                                        {{ lead.name }}
                                    </button>
                                    <p class="hint">
                                        {{
                                            [
                                                lead.destination ?? 'Place not known',
                                                lead.people ? plural(lead.people, 'person', 'people') : null,
                                            ]
                                                .filter(Boolean)
                                                .join(', ')
                                        }}
                                    </p>
                                </div>
                            </div>
                        </td>
                        <td>
                            <ChannelBadge :channel="lead.channel" />
                            <p
                                v-if="lead.source && lead.source !== (channels[lead.channel]?.label ?? lead.channel)"
                                class="hint mt-1 max-w-[140px] truncate"
                                :title="lead.source"
                            >
                                {{ lead.source }}
                            </p>
                        </td>
                        <td>
                            <span v-if="lead.needs_human && lead.is_open" class="badge tone-red">Needs a person</span
                            ><span v-else-if="lead.is_dormant" class="badge tone-gray">Dormant</span
                            ><StatusBadge v-else set="pipelineStage" :value="lead.stage" />
                        </td>
                        <td class="whitespace-nowrap">
                            <template v-if="lead.travel_date"
                                >{{ date(lead.travel_date) }}
                                <p
                                    class="hint"
                                    :class="daysUntil(lead.travel_date) >= 0 && daysUntil(lead.travel_date) <= 45 && '!text-amber'"
                                >
                                    {{ ago(lead.travel_date) }}
                                </p></template
                            ><span v-else class="text-mut">Not known</span>
                        </td>
                        <td class="right font-semibold">
                            <template v-if="lead.value">{{ money(lead.value) }}</template><span v-else class="font-normal text-mut"
                                >Asking…</span
                            >
                        </td>
                        <td class="whitespace-nowrap text-ink2">
                            {{ lead.last_at ? ago(lead.last_at) : 'None yet' }}
                            <p v-if="lead.last_at" class="hint">{{ lead.they_wrote_last ? 'they wrote' : 'we wrote' }}</p>
                        </td>
                        <td class="whitespace-nowrap">
                            <template v-if="lead.stage === 'lost'"
                                ><span class="hint">{{ lead.lost_reason ?? 'No reason given' }}</span></template
                            >
                            <template v-else-if="lead.follow_up"
                                ><b
                                    :class="
                                        lead.follow_up.is_late
                                            ? 'text-red'
                                            : ago(lead.follow_up.at).includes('hour')
                                              ? 'text-amber'
                                              : 'font-medium'
                                    "
                                    >{{ lead.follow_up.is_late ? `Late, ${ago(lead.follow_up.at)}` : ago(lead.follow_up.at) }}</b
                                >
                                <p class="hint">{{ lead.follow_up.label }}</p></template
                            >
                            <template v-else-if="lead.due"
                                ><b :class="daysUntil(lead.due.on) < 0 ? 'text-red' : 'font-medium'"
                                    >{{ lead.due.kind === 'advance' ? 'Advance' : 'Balance' }}
                                    {{ daysUntil(lead.due.on) < 0 ? 'is late' : ago(lead.due.on) }}</b
                                >
                                <p class="hint">{{ money(lead.due.amount) }}</p></template
                            >
                            <span v-else class="text-mut">Nothing planned</span>
                        </td>
                        <td class="whitespace-nowrap">
                            <template v-if="lead.quote_valid_until"
                                ><b v-if="daysUntil(lead.quote_valid_until) < 0" class="text-red">Expired</b
                                ><template v-else
                                    ><span :class="daysUntil(lead.quote_valid_until) <= 2 && 'font-semibold text-red'">{{
                                        date(lead.quote_valid_until)
                                    }}</span>
                                    <p class="hint">
                                        {{
                                            daysUntil(lead.quote_valid_until) === 0
                                                ? 'last day'
                                                : `${plural(daysUntil(lead.quote_valid_until), 'day')} left`
                                        }}
                                    </p></template
                                ></template
                            >
                        </td>
                        <td>
                            <span v-if="lead.agent" class="flex items-center gap-2"
                                ><Avatar :name="lead.agent.name" :photo="lead.agent.photo" :size="26" />{{
                                    lead.agent.name.split(' ')[0]
                                }}</span
                            ><span v-else class="text-mut">Nobody</span>
                        </td>
                        <td class="stay" @click.stop>
                            <div class="flex justify-end gap-1.5">
                                <Link
                                    v-if="lead.chat && can('inbox')"
                                    :href="route('inbox', { c: lead.chat })"
                                    class="btn btn-ghost btn-icon"
                                    :aria-label="`Open the chat with ${lead.name}`"
                                    title="Open the chat"
                                    ><Icon name="message" :size="16"
                                /></Link>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pager :page="leads" word="deals" />
    </section>

    <Modal
        v-model:open="open"
        side
        :title="detail?.lead.name"
        :sub="detail ? [detail.lead.destination, nights(detail.lead.nights)].filter(Boolean).join(', ') : ''"
        width="460px"
    >
        <div v-if="detail" class="flex flex-col gap-4">
            <section class="panel">
                <p class="mb-2 flex items-center justify-between text-[13px] font-semibold">
                    Where this deal stands<StatusBadge set="pipelineStage" :value="detail.pipeline" />
                </p>
                <ol v-if="detail.pipeline !== 'lost'" class="grid grid-cols-5 gap-1.5">
                    <li v-for="key in order" :key="key">
                        <button
                            type="button"
                            class="w-full rounded-xl px-1 py-2 text-center text-[11px] font-semibold ring-1 transition"
                            :class="
                                key === detail.pipeline
                                    ? 'bg-g700 text-white ring-g700'
                                    : order.indexOf(key) < order.indexOf(detail.pipeline)
                                      ? 'bg-g100 text-brand ring-g100'
                                      : 'bg-card text-ink3 ring-line'
                            "
                            :disabled="key === detail.pipeline || !allowed(key) || loading"
                            :title="allowed(key) ? `Move to ${pipelineStage[key].label}` : undefined"
                            @click="move(key)"
                        >
                            {{ pipelineStage[key].label }}
                        </button>
                    </li>
                </ol>
                <p v-if="detail.pipeline !== 'lost' && detail.pipeline !== 'paid' && can('pipeline', MAKE)" class="hint mt-2">
                    Press a stage to move the deal. Confirmed asks for the booking details, Paid asks for the money you received.
                </p>
            </section>
            <dl class="rows text-[13px]">
                <div
                    v-for="[label, value] in [
                        ['Value', detail.lead.value ? money(detail.lead.value) : 'Not known yet'],
                        [
                            'Travel date',
                            detail.lead.travel_date ? `${date(detail.lead.travel_date)}, ${ago(detail.lead.travel_date)}` : 'Not known yet',
                        ],
                        ['Travellers', people(detail.lead.adults, detail.lead.children) || 'Not known yet'],
                        ['Budget', detail.lead.budget_per_person ? `${money(detail.lead.budget_per_person)} each` : 'Not known yet'],
                        ['Hotel', detail.lead.hotel_category ?? 'Not known yet'],
                        ['Source', detail.lead.source],
                        ['Owner', detail.lead.agent?.name ?? 'Nobody yet'],
                        ['Last message', detail.last_at ? ago(detail.last_at) : 'None yet'],
                        [
                            'Next step',
                            detail.lead.follow_up ? `${detail.lead.follow_up.label}, ${ago(detail.lead.follow_up.at)}` : 'Nothing planned',
                        ],
                        ['Quote valid until', detail.quote_valid_until ? date(detail.quote_valid_until) : 'No quote yet'],
                    ]"
                    :key="label"
                >
                    <dt class="text-ink3">{{ label }}</dt>
                    <dd class="text-right font-medium">{{ value }}</dd>
                </div>
            </dl>
            <section v-if="detail.messages.length">
                <h3 class="h3 mb-2">Latest messages</h3>
                <div class="flex flex-col gap-2.5 rounded-2xl bg-soft p-3">
                    <Bubble v-for="m in detail.messages" :key="m.id" :message="m" :name="detail.lead.name" />
                </div>
            </section>
            <button
                v-if="detail.lead.is_open && can('leads', MAKE)"
                type="button"
                class="self-start text-[12.5px] font-medium text-red hover:underline"
                @click="box.lost = true"
            >
                They will not book, mark lost
            </button>
        </div>
        <template #foot
            ><Link v-if="detail?.chat && can('inbox')" :href="route('inbox', { c: detail.chat })" class="btn btn-ghost"
                ><Icon name="message" :size="16" />Open the chat</Link
            ><Link v-if="detail" :href="route('leads.show', detail.lead.id)" class="btn btn-cta"
                ><Icon name="user" :size="16" />Lead record</Link
            ></template
        >
    </Modal>

    <template v-if="detail">
        <ConfirmBooking v-if="detail.proposal" v-model:open="box.confirm" :lead="detail.lead" :proposal="detail.proposal" />
        <RecordPayment v-if="detail.invoice" v-model:open="box.record" :invoice="detail.invoice" />
        <LostBox v-model:open="box.lost" :lead="detail.lead" :reasons="detail.lost_reasons" />
        <Modal
            v-model:open="box.quote"
            title="You gave a quote"
            sub="Use this when the price went out by phone or on paper. An itinerary sent from TravelSetu moves the deal on its own."
            width="420px"
        >
            <form id="quote-form" @submit.prevent="saveQuote">
                <Field v-slot="{ id }" :label="`Total quoted (${symbol()})`" :error="quote.errors.amount"
                    ><input :id="id" v-model="quote.amount" type="number" min="1" step="any" class="input" required
                /></Field>
            </form>
            <template #foot
                ><button type="button" class="btn btn-ghost" @click="box.quote = false">Cancel</button
                ><button form="quote-form" class="btn btn-cta" :disabled="quote.processing">Move to Quoted</button></template
            >
        </Modal>
    </template>
</template>
