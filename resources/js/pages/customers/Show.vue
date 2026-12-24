<script setup>
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import ScheduleCall from '@/components/calls/ScheduleCall.vue';
import Bubble from '@/components/chat/Bubble.vue';
import CustomerForm from '@/components/customers/CustomerForm.vue';
import OfferBox from '@/components/customers/OfferBox.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Bar from '@/components/ui/Bar.vue';
import ChannelBadge from '@/components/ui/ChannelBadge.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import Stars from '@/components/ui/Stars.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { ago, date, dateTime, daysUntil, longDate, money, people, plural } from '@/lib/format';
import { dueInText } from '@/lib/payments';
import { packState } from '@/lib/words';

const props = defineProps({ customer: Object, tab: String, tabCounts: Object, data: Object, segments: Object, aims: Array, team: Array });
const tabs = [
    ['trips', 'Trips', 'plane', null],
    ['payments', 'Payments', 'receipt', 'payments'],
    ['documents', 'Documents', 'file-text', 'documents'],
    ['messages', 'Messages', 'inbox', 'inbox'],
    ['preferences', 'What they like', 'heart', null],
    ['feedback', 'Feedback', 'star', 'feedback'],
    ['timeline', 'Timeline', 'timeline-event', null],
];
const shown = computed(() => tabs.filter(([, , , page]) => !page || can(page)));
const maker = can('customers', MAKE);
const box = reactive({ edit: false, offer: false, enquiry: false, call: false });
const enquiry = useForm({ destination: '', travel_date: '', adults: 2, children: 0, requests: '' });
const openEnquiry = () => (enquiry.reset(), enquiry.clearErrors(), (box.enquiry = true));
const saveEnquiry = () => enquiry.post(route('customers.enquiry', props.customer.id));
const note = useForm({ body: '', pinned: false });
const saveNote = () =>
    note.post(route('customers.notes.store', props.customer.id), { preserveScroll: true, onSuccess: () => note.reset() });
const pause = () =>
    router.post(route('customers.pause', props.customer.id), { paused: !props.customer.paused_at }, { preserveScroll: true });
async function forget() {
    if (
        await ask(`Remove ${props.customer.name}’s personal details?`, {
            text: 'Name, contacts, chats, identity papers and call recordings are deleted for good. Trips, invoices and payments stay without the name, because tax law wants them kept.',
            action: 'Remove for good',
            danger: true,
        })
    )
        router.delete(route('customers.destroy', props.customer.id));
}
const wishes = { hotel: 'Hotel they like', meal: 'Meals', seat: 'Seat', vehicle: 'Vehicle', likes: 'Likes', avoid: 'Does not like' };
</script>

<template>
    <Head :title="customer.name" />
    <Link :href="route('customers.index')" class="mb-3 inline-flex items-center gap-1 text-[12.5px] font-medium text-ink3 hover:text-brand"
        ><Icon name="chevron-left" :size="14" />All customers</Link
    >
    <section class="card mb-4">
        <div class="flex flex-wrap items-start gap-x-4 gap-y-3">
            <Avatar :name="customer.name" :size="54" />
            <div class="min-w-[200px] flex-1">
                <h1 class="text-[21px] leading-tight font-semibold">{{ customer.name }}</h1>
                <p class="mt-1 flex flex-wrap gap-1.5">
                    <span v-for="s in customer.segments" :key="s.key" class="badge" :class="`tone-${s.tone}`"
                        ><Icon :name="s.icon" :size="12" />{{ s.name }}</span
                    ><span v-if="customer.paused_at" class="badge tone-red" :title="customer.pause_reason"
                        ><Icon name="player-pause" :size="12" />No offers</span
                    >
                </p>
                <p class="hint mt-1.5">
                    {{ [customer.phone, customer.email].filter(Boolean).join(', ') || 'No contact details' }}. With you since
                    {{ date(customer.since) }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a
                    v-if="customer.phone"
                    :href="`tel:${customer.phone}`"
                    class="btn btn-ghost btn-icon"
                    :aria-label="`Call ${customer.phone}`"
                    :title="customer.phone"
                    ><Icon name="phone" :size="16"
                /></a>
                <template v-if="maker">
                    <button type="button" class="btn btn-ghost btn-sm" @click="box.edit = true">
                        <Icon name="edit" :size="15" />Change
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm" @click="box.offer = true">
                        <Icon name="gift" :size="15" />Send an offer
                    </button>
                    <button v-if="can('leads', MAKE)" type="button" class="btn btn-cta btn-sm" @click="openEnquiry">
                        <Icon name="plus" :size="15" />New enquiry
                    </button>
                </template>
                <Menu v-if="maker" width="250px">
                    <Link v-if="customer.lead && can('leads')" :href="route('leads.show', customer.lead.id)" class="item"
                        ><Icon name="target" />Open the latest lead</Link
                    >
                    <button v-if="customer.lead && can('calls', MAKE)" type="button" class="item" @click="box.call = true">
                        <Icon name="phone-call" />Plan a call
                    </button>
                    <button type="button" class="item" @click="pause">
                        <Icon :name="customer.paused_at ? 'player-play' : 'player-pause'" />{{
                            customer.paused_at ? 'Allow offers again' : 'Stop all offers'
                        }}
                    </button>
                    <template v-if="can('customers', CHECK)"
                        ><hr />
                        <button type="button" class="item danger" @click="forget">
                            <Icon name="trash" />Remove personal details
                        </button></template
                    >
                </Menu>
            </div>
        </div>
        <dl class="mt-4 grid grid-cols-2 gap-x-5 gap-y-3 border-t border-line pt-4 md:grid-cols-4">
            <div>
                <dt class="eyebrow">Trips</dt>
                <dd class="mt-0.5 text-[14.5px] font-semibold">{{ customer.trips_count }}</dd>
                <dd class="hint">
                    {{ customer.referrals_count ? `sent you ${plural(customer.referrals_count, 'person', 'people')}` : 'no referral yet' }}
                </dd>
            </div>
            <div>
                <dt class="eyebrow">Lifetime value</dt>
                <dd class="num mt-0.5 text-[14.5px] font-semibold">{{ money(customer.spent) }}</dd>
                <dd class="hint">paid so far</dd>
            </div>
            <div>
                <dt class="eyebrow">{{ customer.next_trip_on ? 'Next trip' : 'Last trip' }}</dt>
                <dd class="mt-0.5 text-[14.5px] font-semibold">
                    {{ customer.next_trip_on ? date(customer.next_trip_on) : (customer.last_destination ?? 'None yet') }}
                </dd>
                <dd class="hint">
                    {{
                        customer.next_trip_on
                            ? daysUntil(customer.next_trip_on) > 0
                                ? `in ${plural(daysUntil(customer.next_trip_on), 'day')}`
                                : 'travelling now'
                            : customer.last_back_on
                              ? `back ${ago(customer.last_back_on)}`
                              : ''
                    }}
                </dd>
            </div>
            <div>
                <dt class="eyebrow">Next occasion</dt>
                <dd class="mt-0.5 text-[14.5px] font-semibold">{{ customer.occasion ? customer.occasion.kind : 'None in 60 days' }}</dd>
                <dd class="hint">
                    {{
                        customer.occasion
                            ? `${date(customer.occasion.date)}, ${customer.occasion.days ? `in ${plural(customer.occasion.days, 'day')}` : 'today'}`
                            : customer.born_on
                              ? ''
                              : 'Add their birthday'
                    }}
                </dd>
            </div>
        </dl>
        <p v-if="customer.notes" class="panel mt-4 text-[13px]"><span class="hint block">What we know</span>{{ customer.notes }}</p>
    </section>

    <nav class="seg mb-4 !flex" aria-label="Parts of this customer">
        <Link
            v-for="[key, label, icon] in shown"
            :key="key"
            :href="route('customers.show', { customer: customer.id, ...(key === 'trips' ? {} : { tab: key }) })"
            preserve-state
            preserve-scroll
            :only="['tab', 'data', 'tabCounts', 'customer']"
            :class="{ on: tab === key }"
            ><Icon :name="icon" :size="15" />{{ label
            }}<span v-if="tabCounts[key]" class="text-[11px] opacity-70">{{ tabCounts[key] }}</span></Link
        >
    </nav>

    <section v-if="data.locked" class="card">
        <Empty icon="lock" title="Your role can’t open this part" text="Ask the owner of your agency if you need it." />
    </section>

    <div v-else-if="tab === 'trips'" class="flex flex-col gap-3">
        <section v-if="data.enquiries.length" class="card">
            <h2 class="h3 mb-1">Open enquiries</h2>
            <ul class="rows">
                <li v-for="lead in data.enquiries" :key="lead.id">
                    <span
                        ><Link :href="route('leads.show', lead.id)" class="link font-semibold">{{ lead.destination ?? 'A new trip' }}</Link
                        ><span class="hint block">{{ lead.ref }}</span></span
                    ><StatusBadge :value="lead.status" />
                </li>
            </ul>
        </section>
        <section v-if="!data.trips.length" class="card">
            <Empty icon="plane" title="No trip yet" text="It shows up here once they book." />
        </section>
        <article v-for="trip in data.trips" :key="trip.id" class="card">
            <header class="flex flex-wrap items-center gap-x-3 gap-y-1.5">
                <h2 class="h3">{{ trip.title }}</h2>
                <StatusBadge set="tripStatus" :value="trip.status" /><b class="num ml-auto">{{
                    trip.total ? money(trip.total, trip.currency) : ''
                }}</b>
            </header>
            <p class="hint">
                {{ date(trip.starts_on) }} to {{ date(trip.ends_on) }}, {{ people(trip.adults, trip.children)
                }}{{ trip.group_type ? `, ${trip.group_type.toLowerCase()}` : '' }}{{ trip.owner ? `, looked after by ${trip.owner}` : '' }}
            </p>
            <p v-if="trip.requests" class="panel mt-3 text-[13px]"><span class="hint block">They asked for</span>{{ trip.requests }}</p>
            <div class="mt-3 flex flex-wrap gap-2">
                <Link v-if="can('bookings')" :href="route('bookings.show', trip.id)" class="btn btn-ghost btn-sm"
                    ><Icon name="briefcase" :size="14" />Booking</Link
                ><Link v-if="can('payments')" :href="route('payments.show', trip.id)" class="btn btn-ghost btn-sm"
                    ><Icon name="receipt" :size="14" />Payments</Link
                ><Link v-if="can('documents')" :href="route('documents.show', trip.id)" class="btn btn-ghost btn-sm"
                    ><Icon name="file-text" :size="14" />Documents</Link
                >
            </div>
        </article>
    </div>

    <div v-else-if="tab === 'payments'" class="flex flex-col gap-3">
        <section v-if="!data.trips.length" class="card"><Empty icon="receipt" title="No payment yet" /></section>
        <article v-for="trip in data.trips" :key="trip.id" class="card">
            <header class="mb-1 flex flex-wrap items-center gap-3">
                <h2 class="h3 mr-auto">{{ trip.title }}</h2>
                <span class="text-[13px]"
                    ><b class="num">{{ money(trip.summary.paid, trip.currency) }}</b> paid{{
                        trip.summary.balance > 0 ? `, ${money(trip.summary.balance, trip.currency)} to come` : ''
                    }}</span
                >
            </header>
            <ul class="rows text-[13px]">
                <li v-for="invoice in trip.invoices" :key="invoice.id">
                    <span class="min-w-0"
                        ><b class="block font-medium">{{ invoice.title }}</b
                        ><span class="hint"
                            ><span class="num">{{ invoice.number }}</span
                            >, {{ invoice.status === 'paid' ? `paid ${date(invoice.paid_at)}` : dueInText(invoice.due_on) }}</span
                        ></span
                    ><span class="flex items-center gap-2.5"
                        ><b class="num font-semibold">{{ money(invoice.amount, invoice.currency) }}</b
                        ><StatusBadge set="invoiceStatus" :value="invoice.status"
                    /></span>
                </li>
                <li v-if="!trip.invoices.length" class="hint">Written down by hand, without an invoice.</li>
            </ul>
            <Link :href="route('payments.show', trip.id)" class="link mt-2 inline-block text-[13px]">Open the ledger</Link>
        </article>
    </div>

    <div v-else-if="tab === 'documents'" class="flex flex-col gap-3">
        <section v-if="!data.trips.length" class="card"><Empty icon="file-text" title="No document yet" /></section>
        <article v-for="trip in data.trips" :key="trip.id" class="card">
            <header class="mb-2 flex flex-wrap items-center gap-3">
                <h2 class="h3 mr-auto">{{ trip.title }}</h2>
                <span class="badge" :class="`tone-${packState[trip.ready.state].tone}`">{{ packState[trip.ready.state].label }}</span><Link
                    :href="route('documents.show', trip.id)"
                    class="btn btn-ghost btn-sm"
                    >Open</Link
                >
            </header>
            <Bar :value="trip.ready.percent" label="Pack ready" />
            <p class="hint mt-1">{{ trip.ready.percent }}% ready, {{ trip.ready.received }} of {{ trip.ready.total }} papers received</p>
            <ul class="rows mt-2 text-[13px]">
                <li v-for="person in trip.travellers" :key="person.name" class="!items-start">
                    <span
                        ><b class="block font-medium">{{ person.name }}</b
                        ><span class="hint">{{ person.relation ?? 'Lead traveller' }}</span></span
                    ><span class="flex flex-wrap justify-end gap-1.5"
                        ><span
                            v-for="paper in person.papers"
                            :key="paper.type"
                            class="inline-flex items-center gap-1.5 text-[12px]"
                            :title="paper.expires_on ? `Valid until ${date(paper.expires_on)}` : ''"
                            >{{ paper.type }}<StatusBadge set="documentStatus" :value="paper.status" /></span
                        ><span v-if="!person.papers.length" class="hint">Nothing yet</span></span
                    >
                </li>
            </ul>
        </article>
    </div>

    <div v-else-if="tab === 'messages'" class="grid items-start gap-3 lg:grid-cols-2">
        <section v-if="!data.chats.length" class="card lg:col-span-2"><Empty icon="inbox" title="No message yet" /></section>
        <article v-for="chat in data.chats" :key="chat.id" class="card">
            <header class="mb-3 flex items-center gap-2">
                <ChannelBadge :channel="chat.channel" /><span class="hint mr-auto">{{ chat.at ? ago(chat.at) : '' }}</span
                ><Link :href="route('inbox', { chat: chat.id })" class="btn btn-ghost btn-sm">Open in the inbox</Link>
            </header>
            <div class="flex flex-col gap-2">
                <Bubble
                    v-for="message in chat.messages"
                    :key="message.id"
                    :message="message"
                    :name="customer.name"
                    :channel="chat.channel"
                />
            </div>
        </article>
    </div>

    <div v-else-if="tab === 'preferences'" class="grid items-start gap-4 lg:grid-cols-2">
        <section class="card">
            <header class="mb-1 flex items-center justify-between">
                <h2 class="h3">What they like</h2>
                <button v-if="maker" type="button" class="btn btn-ghost btn-sm" @click="box.edit = true">
                    <Icon name="pencil" :size="14" />Change
                </button>
            </header>
            <ul class="rows text-[13px]">
                <li v-for="(label, key) in wishes" :key="key">
                    <span class="text-ink3">{{ label }}</span><b
                        class="text-right font-medium"
                        :class="!customer.preferences[key] && 'text-mut'"
                        >{{ customer.preferences[key] ?? 'Not known' }}</b
                    >
                </li>
                <li>
                    <span class="text-ink3">Birthday</span
                    ><b class="font-medium" :class="!customer.born_on && 'text-mut'">{{
                        customer.born_on ? longDate(customer.born_on) : 'Not known'
                    }}</b>
                </li>
                <li>
                    <span class="text-ink3">Anniversary</span
                    ><b class="font-medium" :class="!customer.married_on && 'text-mut'">{{
                        customer.married_on ? longDate(customer.married_on) : 'Not known'
                    }}</b>
                </li>
                <li>
                    <span class="text-ink3">Language</span
                    ><b class="font-medium" :class="!customer.language && 'text-mut'">{{ customer.language ?? 'Not known' }}</b>
                </li>
            </ul>
        </section>
        <div class="flex flex-col gap-4">
            <section class="card">
                <h2 class="h3 mb-1">What their trips say</h2>
                <ul class="rows text-[13px]">
                    <li v-for="(value, label) in data.usual" :key="label">
                        <span class="text-ink3">{{ label }}</span><b class="text-right font-medium">{{ value }}</b>
                    </li>
                    <li>
                        <span class="text-ink3">Places</span
                        ><b class="text-right font-medium">{{ data.places.join(', ') || 'None yet' }}</b>
                    </li>
                </ul>
            </section>
            <section class="card">
                <h2 class="h3 mb-3">Notes</h2>
                <form v-if="maker" class="mb-3" @submit.prevent="saveNote">
                    <textarea
                        v-model="note.body"
                        class="input"
                        rows="2"
                        placeholder="Write a note for the team"
                        aria-label="Note"
                        maxlength="2000"
                    />
                    <p v-if="note.errors.body" class="error">{{ note.errors.body }}</p>
                    <div class="mt-2 flex items-center justify-between">
                        <label class="flex items-center gap-2 text-[12.5px]"
                            ><input v-model="note.pinned" type="checkbox" class="check" />Keep on top</label
                        ><button class="btn btn-solid btn-sm" :disabled="note.processing">Save note</button>
                    </div>
                </form>
                <Empty v-if="!data.notes.length" small icon="edit" title="No note yet" />
                <ul>
                    <li v-for="n in data.notes" :key="n.id" class="border-t border-line py-3 first:border-0">
                        <p class="text-[13.5px] whitespace-pre-line">{{ n.body }}</p>
                        <p class="hint">
                            <Icon v-if="n.pinned" name="star" :size="12" class="mr-1 inline text-amber" />{{ n.by?.name ?? 'Team' }},
                            {{ ago(n.at) }}
                        </p>
                    </li>
                </ul>
            </section>
        </div>
    </div>

    <div v-else-if="tab === 'feedback'" class="grid items-start gap-4 lg:grid-cols-2">
        <section class="card">
            <h2 class="h3 mb-1">Reviews</h2>
            <Empty v-if="!data.reviews.length" small icon="star" title="No review yet" text="It is asked for by itself after each trip." />
            <ul class="rows">
                <li v-for="review in data.reviews" :key="review.id" class="!block">
                    <p class="flex items-center gap-2">
                        <Stars :value="review.rating" /><b class="text-[13px] font-medium">{{ review.trip }}</b
                        ><span v-if="review.is_private" class="badge tone-red ml-auto">Only you see it</span>
                    </p>
                    <p class="mt-1 text-[13px]">{{ review.body }}</p>
                    <p class="hint mt-1">
                        {{ dateTime(review.submitted_at) }}{{ review.reply_status === 'approved' ? '. You replied.' : '' }}
                    </p>
                </li>
            </ul>
        </section>
        <section class="card">
            <h2 class="h3 mb-1">People they sent</h2>
            <Empty v-if="!data.referrals.length" small icon="share" title="Nobody yet" />
            <ul class="rows text-[13px]">
                <li v-for="r in data.referrals" :key="r.id">
                    <span
                        ><b class="block font-medium">{{ r.name }}</b
                        ><span class="hint">{{ ago(r.at) }}</span></span
                    ><span class="badge" :class="{ asked: 'tone-gray', received: 'tone-blue', booked: 'tone-green' }[r.status]">{{
                        { asked: 'Asked', received: 'Got in touch', booked: 'Booked' }[r.status]
                    }}</span>
                </li>
            </ul>
        </section>
    </div>

    <section v-else class="card">
        <Empty v-if="!data.events.length" icon="timeline-event" title="Nothing here yet" />
        <ol v-else class="relative ml-3 border-l-2 border-line pl-5">
            <li v-for="(event, i) in data.events" :key="i" class="relative pb-4 last:pb-0">
                <span
                    class="absolute top-0.5 -left-[33px] flex size-6 items-center justify-center rounded-full bg-g100 text-brand ring-4 ring-card"
                    ><Icon :name="event.icon" :size="13"
                /></span>
                <p class="text-[13.5px] font-medium">{{ event.text }}</p>
                <p v-if="event.sub" class="line-clamp-2 text-[13px] text-ink2">{{ event.sub }}</p>
                <p class="hint">{{ dateTime(event.at) }}</p>
            </li>
        </ol>
    </section>

    <CustomerForm v-model:open="box.edit" :customer="customer" />
    <OfferBox v-model:open="box.offer" :customer="customer" />
    <ScheduleCall v-if="customer.lead" v-model:open="box.call" :lead="customer.lead" :team="team" :aims="aims" stage="remarketing" />
    <Modal
        v-model:open="box.enquiry"
        title="New enquiry"
        :sub="`${customer.name} wants to travel again. Contact details and wishes are filled in for you.`"
        width="500px"
    >
        <form id="enquiry-form" class="flex flex-col gap-4" @submit.prevent="saveEnquiry">
            <Field v-slot="{ id }" label="Where to" optional :error="enquiry.errors.destination"
                ><input :id="id" v-model="enquiry.destination" class="input" maxlength="120"
            /></Field>
            <div class="grid grid-cols-3 gap-3">
                <Field v-slot="{ id }" label="Travel date" optional :error="enquiry.errors.travel_date"
                    ><input :id="id" v-model="enquiry.travel_date" type="date" class="input" /></Field
                ><Field v-slot="{ id }" label="Adults" :error="enquiry.errors.adults"
                    ><input :id="id" v-model="enquiry.adults" type="number" min="1" class="input" required /></Field
                ><Field v-slot="{ id }" label="Children"
                    ><input :id="id" v-model="enquiry.children" type="number" min="0" class="input"
                /></Field>
            </div>
            <Field v-slot="{ id }" label="What they asked for" optional>
                <textarea :id="id" v-model="enquiry.requests" class="input" rows="3" maxlength="2000" />
            </Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="box.enquiry = false">Cancel</button
            ><button form="enquiry-form" class="btn btn-cta" :disabled="enquiry.processing">Open the enquiry</button></template
        >
    </Modal>
</template>
