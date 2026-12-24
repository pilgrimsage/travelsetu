<script setup>
import { Link } from '@inertiajs/vue3';
import Avatar from '@/components/ui/Avatar.vue';
import Bar from '@/components/ui/Bar.vue';
import Empty from '@/components/ui/Empty.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can, MAKE } from '@/lib/access';
import { ago, date, dateTime, minutes, money, nights, people, plural, shortMoney } from '@/lib/format';
import { eventKinds } from '@/lib/words';

defineProps({ lead: { type: Object, required: true }, data: { type: Object, required: true } });
defineEmits(['edit', 'transfer', 'goto']);
</script>

<template>
    <div class="flex flex-col gap-4">
        <section class="card">
            <header class="mb-4 flex flex-wrap items-baseline gap-x-3">
                <h2 class="h3">Where this customer is</h2>
                <p class="hint">
                    {{ lead.stage.stage ? `Stage ${lead.stage.stage}, ${lead.stage.name}. ` : '' }}{{ lead.stage.detail }}.
                    {{ plural(lead.days_open, 'day') }} since the enquiry.
                </p>
            </header>
            <ol class="scroll-thin flex gap-1 overflow-x-auto">
                <li
                    v-for="(step, i) in lead.steps"
                    :key="step.label"
                    class="chevron min-w-[112px] flex-1 px-5 py-2.5 text-center"
                    :class="[
                        step.done ? 'bg-g100 text-brand' : step.current ? 'bg-coral-bg text-coral-ink' : 'bg-soft text-mut',
                        i === 0 && 'first',
                    ]"
                >
                    <span class="block text-[12.5px] font-semibold">{{ step.label }}</span><span class="block text-[11px]">{{
                        step.done ? 'Done' : step.current ? 'Now' : 'Later'
                    }}</span>
                </li>
            </ol>
        </section>

        <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
            <div class="card card-sm">
                <p class="hint">Where they came from</p>
                <p class="text-[16px] font-semibold">{{ lead.source }}</p>
                <Link v-if="lead.campaign && can('marketing')" :href="route('marketing.show', lead.campaign.id)" class="link text-[12px]"
                    >Open the campaign</Link
                >
                <p v-else class="hint">
                    First reply {{ lead.first_reply_minutes === null ? 'not sent yet' : `after ${minutes(lead.first_reply_minutes)}` }}
                </p>
            </div>
            <div class="card card-sm">
                <p class="hint">What it is worth</p>
                <p class="text-[16px] font-semibold">{{ lead.value ? money(lead.value) : 'Not known yet' }}</p>
                <p class="hint">
                    {{
                        lead.booked_amount
                            ? 'Booked'
                            : lead.quoted_amount
                              ? 'Quoted'
                              : lead.value
                                ? 'From their budget'
                                : 'Ask for the budget'
                    }}
                </p>
            </div>
            <div class="card card-sm">
                <p class="hint">Who looks after them</p>
                <p class="text-[16px] font-semibold">{{ lead.agent?.name ?? 'Nobody yet' }}</p>
                <button v-if="can('leads', MAKE)" type="button" class="link text-[12px]" @click="$emit('transfer')">Hand over</button>
            </div>
            <div class="card card-sm">
                <p class="hint">Worth so far</p>
                <p class="text-[16px] font-semibold">{{ money(lead.customer?.spent ?? 0) }}</p>
                <p class="hint">{{ lead.customer?.trips ? plural(lead.customer.trips, 'trip') : 'First trip with us' }}</p>
            </div>
        </div>

        <div class="grid items-start gap-4 lg:grid-cols-[1.5fr_1fr]">
            <div class="flex flex-col gap-4">
                <section class="card">
                    <h2 class="h3">In short</h2>
                    <p class="mt-1.5 text-[13.5px] leading-relaxed text-ink2">{{ data.summary }}</p>
                    <p v-if="data.next" class="mt-3 flex items-start gap-2 rounded-xl bg-g50 px-3.5 py-2.5 text-[13px] text-brand">
                        <Icon name="arrow-right" :size="16" class="mt-0.5" /><span><b>Next:</b> {{ data.next }}</span>
                    </p>
                </section>
                <section class="card">
                    <header class="mb-2 flex items-center justify-between">
                        <h2 class="h3">The trip</h2>
                        <button v-if="can('leads', MAKE)" type="button" class="btn btn-ghost btn-sm" @click="$emit('edit')">
                            <Icon name="edit" :size="14" />Change
                        </button>
                    </header>
                    <p v-if="lead.missing.length" class="mb-2 rounded-xl bg-amber-bg px-3.5 py-2 text-[12.5px] text-amber">
                        Still missing: {{ lead.missing.join(', ') }}.
                    </p>
                    <dl class="rows">
                        <div
                            v-for="[label, value] in [
                                ['Destination', lead.destination],
                                ['Dates', [date(lead.travel_date), nights(lead.nights), lead.date_flexibility].filter(Boolean).join(', ')],
                                ['Travellers', people(lead.adults, lead.children)],
                                ['Kind of trip', lead.trip_type],
                                ['Hotel', lead.hotel_category],
                                ['Budget per person', lead.budget_per_person ? money(lead.budget_per_person) : null],
                                ['Pickup and drop', [lead.pickup, lead.drop_off].filter(Boolean).join(' to ')],
                                ['Language', lead.language],
                                ['They asked for', lead.requests],
                            ]"
                            :key="label"
                        >
                            <dt>{{ label }}</dt>
                            <dd :class="!value && '!font-normal text-mut'">{{ value || 'Not known yet' }}</dd>
                        </div>
                    </dl>
                </section>
                <section class="card">
                    <header class="mb-1 flex items-center justify-between">
                        <h2 class="h3">Latest activity</h2>
                        <button type="button" class="link text-[13px]" @click="$emit('goto', 'timeline')">See all</button>
                    </header>
                    <Empty v-if="!data.events.length" small icon="timeline-event" title="Nothing has happened yet" />
                    <ul v-else>
                        <li v-for="event in data.events" :key="event.id" class="flex gap-3 border-t border-line py-2.5 first:border-0">
                            <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-g50 text-brand"
                                ><Icon :name="eventKinds[event.kind]?.icon ?? 'circle-dot'" :size="16"
                            /></span>
                            <div class="min-w-0 flex-1">
                                <p class="text-[13px] font-medium">{{ event.title }}</p>
                                <p v-if="event.body" class="hint line-clamp-2">{{ event.body }}</p>
                            </div>
                            <span class="hint shrink-0">{{ ago(event.at) }}</span>
                        </li>
                    </ul>
                </section>
            </div>
            <div class="flex flex-col gap-4">
                <section v-if="lead.gates.length" class="card">
                    <h2 class="h3">Ready for the next stage?</h2>
                    <p class="hint mb-1">{{ lead.stage.team }}</p>
                    <ul class="rows">
                        <li v-for="gate in lead.gates" :key="gate.label">
                            <span class="flex items-center gap-2" :class="!gate.met && 'text-ink3'"
                                ><Icon
                                    :name="gate.met ? 'circle-check' : 'circle-dashed'"
                                    :size="17"
                                    :class="gate.met ? 'text-g500' : 'text-amber'"
                                />{{ gate.label }}</span
                            >
                        </li>
                    </ul>
                </section>
                <section class="card">
                    <header class="mb-1 flex items-baseline justify-between">
                        <h2 class="h3">Score</h2>
                        <b>{{ lead.score }} of 100</b>
                    </header>
                    <ul class="rows">
                        <li v-for="part in lead.parts" :key="part.label">
                            <span class="flex items-center gap-2" :class="!part.met && 'text-mut'"
                                ><Icon :name="part.met ? 'circle-check' : 'circle-x'" :size="16" :class="part.met && 'text-g500'" />{{
                                    part.label
                                }}</span
                            ><span class="num text-mut">+{{ part.met ? part.points : 0 }}</span>
                        </li>
                    </ul>
                </section>
                <section v-if="data.money || data.quote" class="card">
                    <h2 class="h3 mb-1">Linked records</h2>
                    <ul class="rows">
                        <li v-if="data.quote">
                            <button type="button" class="text-left" @click="$emit('goto', 'itineraries')">
                                <span class="block font-medium hover:text-brand"
                                    >Itinerary {{ data.quote.ref }}, version {{ data.quote.number }}</span
                                ><span class="hint">{{
                                    data.quote.views
                                        ? `Opened ${plural(data.quote.views, 'time')}`
                                        : data.quote.sent_at
                                          ? 'Not opened yet'
                                          : 'Draft'
                                }}</span></button
                            ><b class="num">{{ data.quote.total ? shortMoney(data.quote.total, data.quote.currency) : '' }}</b>
                        </li>
                        <li v-if="lead.trip">
                            <button type="button" class="text-left" @click="$emit('goto', 'bookings')">
                                <span class="block font-medium hover:text-brand">Booking {{ lead.trip.ref }}</span
                                ><span class="hint">{{ date(lead.trip.starts_on) }}</span></button
                            ><StatusBadge set="tripStatus" :value="lead.trip.status" />
                        </li>
                        <li v-if="data.readiness">
                            <button type="button" class="w-full text-left" @click="$emit('goto', 'documents')">
                                <span class="mb-1.5 flex justify-between font-medium"
                                    ><span>Papers</span><span>{{ data.readiness.percent }}%</span></span
                                ><Bar :value="data.readiness.percent" label="Papers ready" />
                            </button>
                        </li>
                        <li v-if="data.money">
                            <button type="button" class="text-left" @click="$emit('goto', 'payments')">
                                <span class="block font-medium hover:text-brand">Paid {{ money(data.money.paid) }}</span
                                ><span class="hint" :class="data.money.overdue && '!text-red'">{{
                                    data.money.balance > 0 ? `${money(data.money.balance)} to come` : 'Nothing left to pay'
                                }}</span>
                            </button>
                        </li>
                    </ul>
                </section>
                <section v-if="data.transfers.length" class="card">
                    <h2 class="h3 mb-1">Handovers</h2>
                    <ul>
                        <li v-for="t in data.transfers" :key="t.id" class="border-t border-line py-2.5 first:border-0">
                            <p class="flex items-center gap-2 text-[13px] font-medium">
                                <Avatar :name="t.to ?? ''" :size="22" />{{ t.from ?? 'Nobody' }} to {{ t.to }}
                            </p>
                            <p class="hint mt-0.5">{{ t.reason }}. {{ dateTime(t.at) }}</p>
                        </li>
                    </ul>
                </section>
                <section v-if="data.others.length" class="card">
                    <h2 class="h3 mb-1">Other enquiries from them</h2>
                    <ul class="rows">
                        <li v-for="other in data.others" :key="other.id">
                            <Link :href="route('leads.show', other.id)" class="font-medium hover:text-brand">{{
                                other.destination ?? other.ref
                            }}</Link><StatusBadge :value="other.status" />
                        </li>
                    </ul>
                </section>
            </div>
        </div>
    </div>
</template>

<style scoped>
.chevron {
    clip-path: polygon(0 0, calc(100% - 12px) 0, 100% 50%, calc(100% - 12px) 100%, 0 100%, 12px 50%);
    margin-left: -8px;
}
.chevron.first {
    clip-path: polygon(0 0, calc(100% - 12px) 0, 100% 50%, calc(100% - 12px) 100%, 0 100%);
    margin-left: 0;
}
</style>
