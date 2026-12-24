<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PaperStyle from '@/components/payments/PaperStyle.vue';
import RecordPayment from '@/components/payments/RecordPayment.vue';
import DateRange from '@/components/ui/DateRange.vue';
import Empty from '@/components/ui/Empty.vue';
import Menu from '@/components/ui/Menu.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Pager from '@/components/ui/Pager.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import Stat from '@/components/ui/Stat.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { date, dateTime, money, number, plural } from '@/lib/format';
import { copy } from '@/lib/notice';
import { dueText, invoiceKinds, lists } from '@/lib/payments';
import { setQuery, withQuery } from '@/lib/query';
import { paymentMethods } from '@/lib/words';

const props = defineProps({
    view: String,
    list: String,
    status: String,
    q: String,
    range: Object,
    amounts: Object,
    trips: Object,
    invoices: Object,
    received: Object,
    receivedTotal: Number,
    tcsTotal: Number,
    style: Object,
});
const views = { schedule: 'Schedule', invoices: 'Invoices', received: 'Money received' };
const statuses = { '': 'All', draft: 'Draft', sent: 'Link sent', overdue: 'Overdue', paid: 'Paid', cancelled: 'Cancelled' };
const maker = can('payments', MAKE);
const checker = can('payments', CHECK);
const styling = ref(false);
const recording = ref(false);
const picked = ref(null);
const record = (invoice) => ((picked.value = invoice), (recording.value = true));
const act = (name, invoice) => router.post(route(name, invoice.id), {}, { preserveScroll: true });
const sheet = (view) =>
    route('payments.export', {
        view,
        ...(props.range.key === 'custom' ? { range: 'custom', from: props.range.from, to: props.range.to } : { range: props.range.key }),
    });
const download = computed(() => (props.view === 'received' ? sheet('received') : route('payments.export')));
</script>

<template>
    <PageHead title="Payments" sub="Every trip, what is paid and what comes next. Reminders go out by themselves.">
        <SearchBox class="w-full sm:w-56" placeholder="Customer or trip" :value="q" @search="(q) => setQuery({ q })" />
        <button v-if="checker" type="button" class="btn btn-ghost" @click="styling = true"><Icon name="file-pencil" />Paper look</button>
        <a v-if="checker" :href="download" class="btn btn-ghost btn-icon" aria-label="Download as Excel" title="Download as Excel"
            ><Icon name="download"
        /></a>
    </PageHead>
    <nav class="seg mb-4" aria-label="Show">
        <button
            v-for="(label, key) in views"
            :key="key"
            type="button"
            :class="{ on: view === key }"
            @click="setQuery({ view: key === 'schedule' ? null : key, status: null, list: null })"
        >
            {{ label }}
        </button>
    </nav>

    <template v-if="view === 'schedule'">
        <div class="mb-4 grid grid-cols-2 gap-2.5 md:grid-cols-3 xl:grid-cols-5">
            <Stat
                v-for="(item, key) in lists"
                :key="key"
                :label="item.label"
                :value="['settled', 'refund'].includes(key) ? number(amounts[key].count) : money(amounts[key].amount)"
                :text="['settled', 'refund'].includes(key) ? item.text : `${plural(amounts[key].count, 'trip')}, ${item.text}`"
                :icon="item.icon"
                :tone="item.tone"
                :href="withQuery({ list: list === key ? null : key })"
                :active="list === key"
            />
        </div>
        <section class="card card-flush">
            <header class="flex flex-wrap items-center gap-2 px-5 pt-4 pb-3">
                <h2 class="h3 mr-auto">{{ list ? lists[list].label : 'Payment schedule' }}</h2>
                <Link v-if="list" :href="withQuery({ list: null })" class="btn btn-ghost btn-sm" preserve-scroll
                    ><Icon name="x" :size="14" />Show all {{ number(amounts.all.count) }}</Link
                >
            </header>
            <Empty
                v-if="!trips.data.length"
                icon="receipt"
                :title="q ? 'Nothing matches' : 'No trip in this list'"
                :text="q ? 'Try another name.' : 'A trip shows up here when you confirm a booking on a lead.'"
            />
            <div v-else class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Customer</th>
                            <th class="right">Total</th>
                            <th>First payment</th>
                            <th>Next payment</th>
                            <th>Papers</th>
                            <th class="stay"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="trip in trips.data" :key="trip.id">
                            <td>
                                <Link :href="route('payments.show', trip.id)" class="row-link font-semibold">{{
                                    trip.customer.name
                                }}</Link><span class="hint block">{{ trip.title }}, {{ date(trip.starts_on) }}</span>
                            </td>
                            <td class="right num font-semibold">
                                {{ money(trip.summary.charged - trip.summary.credited, trip.currency) }}
                            </td>
                            <td>
                                <span v-if="trip.first" class="inline-flex items-center gap-2 whitespace-nowrap"
                                    ><span class="num">{{ money(trip.first.amount, trip.currency) }}</span
                                    ><StatusBadge set="invoiceStatus" :value="trip.first.status" /></span
                                ><span v-else class="text-mut">None</span>
                            </td>
                            <td>
                                <template v-if="trip.next"
                                    ><b class="num font-semibold whitespace-nowrap">{{ money(trip.next.remaining, trip.currency) }}</b
                                    ><span
                                        class="block text-[12px] whitespace-nowrap"
                                        :class="trip.next.status === 'overdue' ? 'font-medium text-red' : 'text-ink3'"
                                        >{{ invoiceKinds[trip.next.kind] }}. {{ dueText(trip.next.due_on) }}</span
                                    ></template
                                >
                                <span v-else-if="trip.summary.balance < 0" class="text-[12.5px] whitespace-nowrap text-purple"
                                    >{{ money(-trip.summary.balance, trip.currency) }} to give back</span
                                >
                                <span v-else-if="trip.summary.balance > 0" class="text-[12.5px] whitespace-nowrap text-amber"
                                    >{{ money(trip.summary.balance, trip.currency) }} on no invoice</span
                                >
                                <span v-else class="badge tone-green"><Icon name="check" :size="12" />Settled</span>
                            </td>
                            <td>
                                <span class="flex gap-1.5">
                                    <template v-for="paper in trip.papers" :key="paper.label">
                                        <a
                                            v-if="paper.id"
                                            :href="route('payments.papers.show', paper.id)"
                                            target="_blank"
                                            rel="noopener"
                                            class="badge tone-green hover:underline"
                                            ><Icon name="file-text" :size="12" />{{ paper.label }}</a
                                        >
                                        <span v-else class="badge tone-gray opacity-70">{{ paper.label }}</span>
                                    </template>
                                </span>
                            </td>
                            <td class="stay">
                                <span class="flex items-center justify-end gap-1.5">
                                    <button
                                        v-if="maker && trip.next && trip.next.status === 'draft'"
                                        type="button"
                                        class="btn btn-soft btn-sm"
                                        @click="act('payments.invoices.send', trip.next)"
                                    >
                                        <Icon name="send" :size="14" /><span class="max-sm:sr-only">Send link</span>
                                    </button>
                                    <button
                                        v-else-if="maker && trip.next"
                                        type="button"
                                        class="btn btn-ghost btn-sm"
                                        @click="act('payments.invoices.remind', trip.next)"
                                    >
                                        <Icon name="bell" :size="14" /><span class="max-sm:sr-only">Remind</span>
                                    </button>
                                    <Menu width="210px">
                                        <Link :href="route('payments.show', trip.id)" class="item"
                                            ><Icon name="receipt" />Open the ledger</Link
                                        >
                                        <template v-if="trip.next">
                                            <button v-if="checker" type="button" class="item" @click="record(trip.next)">
                                                <Icon name="coin" />Record a payment
                                            </button>
                                            <button type="button" class="item" @click="copy(trip.next.page, 'Payment link copied')">
                                                <Icon name="link" />Copy payment link
                                            </button>
                                        </template>
                                        <a :href="route('payments.statement', trip.id)" target="_blank" rel="noopener" class="item"
                                            ><Icon name="file-text" />Account statement</a
                                        >
                                    </Menu>
                                </span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pager :page="trips" word="trips" />
        </section>
    </template>

    <section v-else-if="view === 'invoices'" class="card card-flush">
        <header class="flex flex-wrap items-center gap-1.5 px-5 pt-4 pb-3">
            <button
                v-for="(label, key) in statuses"
                :key="key"
                type="button"
                class="chip"
                :class="{ on: (status ?? '') === key }"
                @click="setQuery({ status: key })"
            >
                {{ label }}
            </button>
        </header>
        <Empty
            v-if="!invoices.data.length"
            icon="file-invoice"
            title="No invoice here"
            text="Invoices are made when a booking is confirmed."
        />
        <div v-else class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Customer</th>
                        <th class="right">Amount</th>
                        <th class="right">GST in it</th>
                        <th>Status</th>
                        <th>Due</th>
                        <th class="stay"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="invoice in invoices.data" :key="invoice.id">
                        <td>
                            <Link
                                :href="route('payments.show', { trip: invoice.trip_id, view: 'invoices' })"
                                class="row-link num font-semibold"
                                >{{ invoice.number }}</Link><span class="hint block">{{ invoice.title }}</span>
                        </td>
                        <td>
                            {{ invoice.customer }}<span class="hint block">{{ invoice.trip }}</span>
                        </td>
                        <td class="right num font-semibold">
                            {{ money(invoice.amount, invoice.currency)
                            }}<span v-if="invoice.remaining > 0 && invoice.remaining < invoice.amount" class="hint block font-normal"
                                >{{ money(invoice.remaining, invoice.currency) }} left</span
                            >
                        </td>
                        <td class="right num text-ink3">{{ invoice.gst ? money(invoice.gst, invoice.currency) : 'None' }}</td>
                        <td><StatusBadge set="invoiceStatus" :value="invoice.status" /></td>
                        <td class="whitespace-nowrap" :class="invoice.status === 'overdue' && 'font-medium text-red'">
                            {{
                                ['paid', 'cancelled'].includes(invoice.status)
                                    ? date(invoice.paid_at ?? invoice.due_on)
                                    : dueText(invoice.due_on)
                            }}
                        </td>
                        <td class="stay">
                            <span v-if="!['paid', 'cancelled'].includes(invoice.status)" class="flex justify-end gap-1.5">
                                <button
                                    v-if="maker"
                                    type="button"
                                    class="btn btn-ghost btn-sm"
                                    @click="
                                        act(invoice.status === 'draft' ? 'payments.invoices.send' : 'payments.invoices.remind', invoice)
                                    "
                                >
                                    <Icon :name="invoice.status === 'draft' ? 'send' : 'bell'" :size="14" /><span class="max-sm:sr-only">{{
                                        invoice.status === 'draft' ? 'Send link' : 'Remind'
                                    }}</span>
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-ghost btn-icon btn-sm"
                                    :aria-label="`Copy the payment link of ${invoice.number}`"
                                    title="Copy payment link"
                                    @click="copy(invoice.page, 'Payment link copied')"
                                >
                                    <Icon name="link" :size="14" />
                                </button>
                            </span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pager :page="invoices" word="invoices" />
    </section>

    <section v-else class="card card-flush">
        <header class="flex flex-wrap items-center gap-3 px-5 pt-4 pb-3">
            <div class="mr-auto">
                <h2 class="h3">{{ money(receivedTotal) }} received</h2>
                <p class="hint">{{ plural(received.total, 'payment') }}, {{ range.label.toLowerCase() }}</p>
            </div>
            <a v-if="checker && tcsTotal" :href="sheet('tcs')" class="btn btn-ghost btn-sm"
                ><Icon name="download" :size="14" />TCS list, {{ money(tcsTotal) }}</a
            >
            <DateRange :range="range" :options="{ all: 'All time', month: 'This month', last_30: '30 days', year: 'This year' }" />
        </header>
        <Empty v-if="!received.data.length" icon="coin" title="No payment in this time" text="Choose a longer period." />
        <div v-else class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th class="max-sm:hidden">Received</th>
                        <th>Customer</th>
                        <th class="max-sm:hidden">For</th>
                        <th class="max-sm:hidden">How</th>
                        <th class="right">Amount</th>
                        <th>Agreed terms</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="payment in received.data" :key="payment.id">
                        <td class="whitespace-nowrap max-sm:hidden">{{ dateTime(payment.paid_at) }}</td>
                        <td>
                            <Link :href="route('payments.show', payment.trip_id)" class="row-link font-semibold">{{
                                payment.customer
                            }}</Link><span class="hint block">{{ payment.trip }}</span
                            ><span class="hint block sm:hidden"
                                >{{ invoiceKinds[payment.kind] }}, {{ paymentMethods[payment.method] }},
                                {{ dateTime(payment.paid_at) }}</span
                            >
                        </td>
                        <td class="max-sm:hidden">
                            {{ invoiceKinds[payment.kind] }}<span class="hint num block">{{ payment.invoice }}</span>
                        </td>
                        <td class="max-sm:hidden">
                            {{ paymentMethods[payment.method]
                            }}<span class="hint block max-w-48 truncate">{{
                                payment.reference ?? (payment.recorded_by ? `recorded by ${payment.recorded_by}` : '')
                            }}</span>
                        </td>
                        <td class="right num font-semibold">
                            {{ money(payment.amount, payment.currency)
                            }}<span v-if="payment.tcs" class="hint block font-normal"
                                >with {{ money(payment.tcs, payment.currency) }} TCS</span
                            >
                        </td>
                        <td>
                            <a
                                v-if="payment.agreement_id"
                                :href="route('payments.agreements.show', payment.agreement_id)"
                                target="_blank"
                                rel="noopener"
                                class="link inline-flex items-center gap-1.5 whitespace-nowrap"
                                ><Icon name="shield-check" :size="15" />Proof</a
                            ><span v-else class="text-mut">{{ payment.recorded_by ? 'Recorded by hand' : 'None' }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pager :page="received" word="payments" />
    </section>

    <RecordPayment v-model:open="recording" :invoice="picked" />
    <PaperStyle v-if="checker" v-model:open="styling" v-bind="style" />
</template>
