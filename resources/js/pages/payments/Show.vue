<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import InvoiceForm from '@/components/payments/InvoiceForm.vue';
import LedgerForm from '@/components/payments/LedgerForm.vue';
import ProfitSheet from '@/components/payments/ProfitSheet.vue';
import RecordPayment from '@/components/payments/RecordPayment.vue';
import TcsBox from '@/components/payments/TcsBox.vue';
import SendPapers from '@/components/trips/SendPapers.vue';
import TripFolder from '@/components/trips/TripFolder.vue';
import Bar from '@/components/ui/Bar.vue';
import Empty from '@/components/ui/Empty.vue';
import LeadPicker from '@/components/ui/LeadPicker.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { date, dateTime, money, plural } from '@/lib/format';
import { copy } from '@/lib/notice';
import { dueInText, invoiceKinds } from '@/lib/payments';
import { setQuery } from '@/lib/query';
import { paymentMethods } from '@/lib/words';

const props = defineProps({
    view: String,
    trip: Object,
    customer: Object,
    summary: Object,
    tcs: Object,
    lines: Array,
    tags: Array,
    invoices: Array,
    payments: Array,
    papers: Array,
    oldPapers: Array,
    profit: Object,
    team: Array,
    sending: Object,
    folder: Object,
});
const maker = can('payments', MAKE);
const checker = can('payments', CHECK);
const views = computed(() => ({
    ledger: 'Ledger',
    invoices: 'Invoices and papers',
    ...(props.profit ? { profit: 'Profit' } : {}),
    customer: 'Customer',
}));
const box = reactive({ invoice: false, line: false, record: false, send: false, folder: false, find: false });
const picked = ref(null);
const show = (name, invoice = null) => ((picked.value = invoice), (box[name] = true));
const price = computed(() => props.summary.charged - props.summary.credited);
const kept = computed(() => props.summary.paid - props.summary.sent_back);
const share = computed(() => (price.value > 0 ? Math.round((kept.value / price.value) * 100) : 100));
const forgotTcs = computed(
    () =>
        props.tcs.is_on &&
        props.tcs.abroad &&
        !props.tcs.collects &&
        !props.tcs.note &&
        props.trip.status !== 'cancelled' &&
        live.value.some((invoice) => invoice.status !== 'paid'),
);
const live = computed(() => props.invoices.filter((invoice) => invoice.status !== 'cancelled'));
const paper = (kind) => props.papers.find((p) => p.kind === kind);
const isPaid = (kinds) =>
    live.value.some((i) => kinds.includes(i.kind)) && live.value.filter((i) => kinds.includes(i.kind)).every((i) => i.status === 'paid');
const steps = computed(() => [
    { label: 'First payment', text: isPaid(['advance', 'full']) ? 'Paid' : 'Waiting', done: isPaid(['advance', 'full']) },
    {
        label: 'Everything paid',
        text: props.summary.balance <= 0 ? 'Yes' : `${money(props.summary.balance, props.trip.currency)} to come`,
        done: props.summary.balance <= 0,
    },
    {
        label: 'Tax invoice',
        text: paper('tax_invoice')?.paper ? paper('tax_invoice').paper.number : 'Comes out once all is paid',
        done: Boolean(paper('tax_invoice')?.paper),
    },
]);
const act = (name, invoice) => router.post(route(name, invoice.id), {}, { preserveScroll: true });
async function cancelInvoice(invoice) {
    if (
        await ask(`Cancel ${invoice.number}?`, {
            text: 'Its payment link stops working. The number is not used again.',
            action: 'Cancel the invoice',
            danger: true,
        })
    )
        act('payments.invoices.cancel', invoice);
}
async function removeLine(line) {
    if (await ask('Remove this line?', { text: line.text, action: 'Remove', danger: true }))
        router.delete(route('payments.ledger.destroy', [props.trip.id, line.id]), { preserveScroll: true });
}
const issue = (kind, again = false) =>
    router.post(route('payments.papers.store', props.trip.id), { kind, again }, { preserveScroll: true });
async function replace(item) {
    if (
        await ask(`Make ${item.label.toLowerCase()} again?`, {
            text: `${item.paper.number} is kept as an old version. The new one gets its own number and today's details.`,
            action: 'Make it again',
        })
    )
        issue(item.kind, true);
}
</script>

<template>
    <PageHead :title="customer.name" :back="{ href: route('payments.index'), label: 'All payments' }">
        <template #sub
            >{{ trip.title }}, {{ date(trip.starts_on) }} to {{ date(trip.ends_on) }}. {{ trip.ref }}
            <StatusBadge class="ml-1 align-middle" set="tripStatus" :value="trip.status"
        /></template>
        <button
            type="button"
            class="btn btn-ghost btn-icon"
            aria-label="Find another trip"
            title="Find another trip"
            @click="box.find = true"
        >
            <Icon name="search" />
        </button>
        <button type="button" class="btn btn-ghost" @click="box.folder = true"><Icon name="folder" />Trip file</button>
        <Menu width="240px" label="Download">
            <template #trigger="{ toggle, open }"
                ><button type="button" class="btn btn-ghost" :aria-expanded="open" @click="toggle">
                    <Icon name="download" />Download
                </button></template
            >
            <a :href="route('payments.statement', trip.id)" target="_blank" rel="noopener" class="item"
                ><Icon name="receipt" />Account statement</a
            >
            <template v-for="item in papers" :key="item.kind"
                ><a v-if="item.paper" :href="route('payments.papers.show', item.paper.id)" target="_blank" rel="noopener" class="item"
                    ><Icon name="file-text" />{{ item.label }}</a
                ></template
            >
        </Menu>
        <button v-if="maker" type="button" class="btn btn-cta" @click="box.send = true"><Icon name="send" />Send papers</button>
    </PageHead>

    <section class="card mb-4">
        <div class="flex flex-wrap items-end gap-x-8 gap-y-3">
            <div class="mr-auto">
                <p class="text-[12.5px] font-medium text-ink3">{{ summary.balance < 0 ? 'To give back' : 'Still to collect' }}</p>
                <p class="num text-[32px] leading-tight font-semibold tracking-tight" :class="summary.overdue && 'text-red'">
                    {{ money(Math.abs(summary.balance), trip.currency) }}
                </p>
                <p class="hint">
                    of {{ money(price, trip.currency) }}{{ summary.tcs ? `, with ${money(summary.tcs, trip.currency)} TCS` : ''
                    }}<template v-if="summary.next_due"
                        >. {{ money(summary.next_due.amount, trip.currency) }} next, {{ dueInText(summary.next_due.due_on) }}</template
                    >
                </p>
            </div>
            <ol class="flex flex-wrap gap-x-6 gap-y-2 text-[13px]">
                <li v-for="step in steps" :key="step.label" class="flex items-start gap-2">
                    <Icon
                        :name="step.done ? 'circle-check' : 'circle-dashed'"
                        :size="18"
                        :class="step.done ? 'text-brand' : 'text-mut'"
                    /><span
                        ><b class="block font-medium">{{ step.label }}</b
                        ><span class="hint">{{ step.text }}</span></span
                    >
                </li>
            </ol>
        </div>
        <div class="mt-4 flex items-center gap-3 text-[12.5px]">
            <Bar :value="share" :height="8" label="Paid so far" /><span class="shrink-0 font-medium"
                ><span class="num">{{ money(kept, trip.currency) }}</span> received, {{ share }}%</span
            >
        </div>
    </section>
    <p
        v-if="summary.uninvoiced > 0 && trip.status !== 'cancelled'"
        class="mb-4 flex flex-wrap items-center gap-3 rounded-2xl bg-amber-bg px-4 py-3 text-[13px] text-amber"
    >
        <Icon name="alert-circle" /><span class="mr-auto"
            >{{ money(summary.uninvoiced, trip.currency) }} of the price is on no invoice, so the traveller was never asked for it.</span
        ><button v-if="maker" type="button" class="btn btn-ghost btn-sm" @click="show('invoice')">Make an invoice</button>
    </p>
    <p
        v-if="forgotTcs && view !== 'invoices'"
        class="mb-4 flex flex-wrap items-center gap-3 rounded-2xl bg-amber-bg px-4 py-3 text-[13px] text-amber"
    >
        <Icon name="alert-circle" /><span class="mr-auto">This trip goes abroad, but its invoices have no TCS.</span
        ><button type="button" class="btn btn-ghost btn-sm" @click="setQuery({ view: 'invoices' })">Decide</button>
    </p>

    <nav class="seg mb-4" aria-label="Show">
        <button
            v-for="(label, key) in views"
            :key="key"
            type="button"
            :class="{ on: view === key }"
            @click="setQuery({ view: key === 'ledger' ? null : key })"
        >
            {{ label }}
        </button>
    </nav>

    <section v-if="view === 'ledger'" class="card card-flush">
        <header class="flex flex-wrap items-center gap-2 px-5 pt-4 pb-3">
            <div class="mr-auto">
                <h2 class="h3">Ledger</h2>
                <p class="hint">Debit is what they owe. Credit is what they paid or what was taken off.</p>
            </div>
            <button v-if="checker" type="button" class="btn btn-ghost btn-sm" @click="box.line = true">
                <Icon name="plus" :size="14" />Add a line
            </button>
        </header>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>What happened</th>
                        <th class="right">Debit</th>
                        <th class="right">Credit</th>
                        <th class="right">Balance</th>
                        <th v-if="checker"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(line, i) in lines" :key="i">
                        <td class="whitespace-nowrap">{{ date(line.date) }}</td>
                        <td>
                            <span class="font-medium">{{ line.text }}</span><span class="hint block">{{
                                [line.tag, line.by_hand && `added by ${line.by ?? 'someone who left'}`].filter(Boolean).join(', ')
                            }}</span>
                        </td>
                        <td class="right num">{{ line.debit ? money(line.debit, trip.currency) : '' }}</td>
                        <td class="right num text-brand">{{ line.credit ? money(line.credit, trip.currency) : '' }}</td>
                        <td class="right num font-semibold">{{ money(line.balance, trip.currency) }}</td>
                        <td v-if="checker" class="right">
                            <button
                                v-if="line.by_hand"
                                type="button"
                                class="btn btn-ghost btn-icon btn-sm"
                                :aria-label="`Remove ${line.text}`"
                                @click="removeLine(line)"
                            >
                                <Icon name="trash" :size="14" />
                            </button>
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="bg-soft font-semibold">
                        <td />
                        <td>{{ summary.balance > 0 ? 'Still to pay' : summary.balance < 0 ? 'To give back' : 'Settled' }}</td>
                        <td />
                        <td />
                        <td class="right num text-[15px]">{{ money(Math.abs(summary.balance), trip.currency) }}</td>
                        <td v-if="checker" />
                    </tr>
                </tfoot>
            </table>
        </div>
    </section>

    <div v-else-if="view === 'invoices'" class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
        <section class="card card-flush">
            <header class="flex items-center gap-2 px-5 pt-4 pb-3">
                <h2 class="h3 mr-auto">Invoices</h2>
                <button v-if="maker && trip.status !== 'cancelled'" type="button" class="btn btn-ghost btn-sm" @click="show('invoice')">
                    <Icon name="plus" :size="14" />New invoice
                </button>
            </header>
            <Empty v-if="!invoices.length" icon="file-invoice" title="No invoice yet" text="Make one and send its payment link." />
            <ul v-else>
                <li
                    v-for="invoice in invoices"
                    :key="invoice.id"
                    class="border-t border-line px-5 py-4"
                    :class="invoice.status === 'cancelled' && 'opacity-55'"
                >
                    <div class="flex flex-wrap items-start gap-x-4 gap-y-2">
                        <div class="min-w-0 flex-1 basis-52">
                            <p class="text-[14px] font-semibold">{{ invoice.title }}</p>
                            <p class="hint">
                                <span class="num">{{ invoice.number }}</span>,
                                {{ invoice.status === 'paid' ? `paid ${date(invoice.paid_at)}` : dueInText(invoice.due_on)
                                }}{{ invoice.reminders?.length ? `, reminded ${plural(invoice.reminders.length, 'time')}` : '' }}
                            </p>
                            <p v-if="invoice.note" class="mt-1 text-[12.5px] text-amber">{{ invoice.note }}</p>
                        </div>
                        <div class="text-right">
                            <b class="num block text-[15px]">{{ money(invoice.amount, invoice.currency) }}</b><span
                                v-if="invoice.tcs"
                                class="hint block"
                                >with {{ money(invoice.tcs, invoice.currency) }} TCS, {{ invoice.tcs_percent }}%</span
                            ><span v-if="invoice.remaining > 0 && invoice.remaining < invoice.amount" class="hint block"
                                >{{ money(invoice.remaining, invoice.currency) }} left</span
                            >
                        </div>
                        <StatusBadge set="invoiceStatus" :value="invoice.status" />
                    </div>
                    <div class="mt-3 flex flex-wrap items-center gap-1.5">
                        <template v-if="!['paid', 'cancelled'].includes(invoice.status)">
                            <button
                                v-if="maker"
                                type="button"
                                class="btn btn-soft btn-sm"
                                @click="act(invoice.status === 'draft' ? 'payments.invoices.send' : 'payments.invoices.remind', invoice)"
                            >
                                <Icon :name="invoice.status === 'draft' ? 'send' : 'bell'" :size="14" />{{
                                    invoice.status === 'draft' ? 'Send payment link' : 'Send a reminder'
                                }}
                            </button>
                            <button v-if="checker" type="button" class="btn btn-ghost btn-sm" @click="show('record', invoice)">
                                <Icon name="coin" :size="14" />Record a payment
                            </button>
                            <button type="button" class="btn btn-ghost btn-sm" @click="copy(invoice.page, 'Payment link copied')">
                                <Icon name="link" :size="14" />Copy link
                            </button>
                            <Menu v-if="maker" width="190px"
                                ><button type="button" class="item" @click="show('invoice', invoice)">
                                    <Icon name="pencil" />Change it</button
                                ><a :href="invoice.page" target="_blank" rel="noopener" class="item"
                                    ><Icon name="external-link" />See the payment page</a
                                ><template v-if="checker && invoice.remaining === invoice.amount"
                                    ><hr />
                                    <button type="button" class="item danger" @click="cancelInvoice(invoice)">
                                        <Icon name="circle-x" />Cancel it
                                    </button></template
                                ></Menu
                            >
                        </template>
                        <a
                            v-for="agreement in invoice.agreements"
                            :key="agreement.id"
                            :href="route('payments.agreements.show', agreement.id)"
                            target="_blank"
                            rel="noopener"
                            class="link inline-flex items-center gap-1.5 text-[12.5px]"
                            ><Icon name="shield-check" :size="15" />{{ agreement.name }} agreed to the terms,
                            {{ dateTime(agreement.at) }}</a
                        >
                    </div>
                </li>
            </ul>
        </section>
        <div class="flex min-w-0 flex-col gap-4">
            <section class="card">
                <h2 class="h3">Papers</h2>
                <ul class="rows mt-1">
                    <li v-for="item in papers" :key="item.kind" class="!items-start">
                        <span class="min-w-0"
                            ><b class="block text-[13px] font-semibold">{{ item.label }}</b
                            ><span class="hint">{{
                                item.paper ? `${item.paper.number}, ${date(item.paper.issued_on)}` : (item.blocked ?? 'Ready to make')
                            }}</span></span
                        >
                        <span class="flex shrink-0 gap-1.5">
                            <template v-if="item.paper"
                                ><a
                                    :href="route('payments.papers.show', item.paper.id)"
                                    target="_blank"
                                    rel="noopener"
                                    class="btn btn-ghost btn-sm"
                                    ><Icon name="eye" :size="14" />Open</a
                                ><button
                                    v-if="maker && item.kind !== 'tax_invoice'"
                                    type="button"
                                    class="btn btn-ghost btn-icon btn-sm"
                                    :aria-label="`Make ${item.label} again`"
                                    title="Make it again"
                                    @click="replace(item)"
                                >
                                    <Icon name="refresh" :size="14" /></button
                            ></template>
                            <button
                                v-else-if="maker"
                                type="button"
                                class="btn btn-soft btn-sm"
                                :disabled="Boolean(item.blocked)"
                                @click="issue(item.kind)"
                            >
                                Make it
                            </button>
                        </span>
                    </li>
                </ul>
                <details v-if="oldPapers.length" class="mt-2 text-[12.5px]">
                    <summary class="cursor-pointer text-ink3">{{ plural(oldPapers.length, 'older version') }}</summary>
                    <ul class="mt-1.5 flex flex-col gap-1">
                        <li v-for="old in oldPapers" :key="old.id">
                            <a :href="route('payments.papers.show', old.id)" target="_blank" rel="noopener" class="link"
                                >{{ old.label }} {{ old.number }}</a
                            >
                        </li>
                    </ul>
                </details>
            </section>
            <TcsBox v-if="tcs.collects || tcs.is_on" :trip="trip" :tcs="tcs" :pan="customer.pan" :maker="maker" />
            <section class="card">
                <h2 class="h3">Money received</h2>
                <p v-if="!payments.length" class="hint mt-1">Nothing yet.</p>
                <ul v-else class="rows mt-1 text-[13px]">
                    <li v-for="payment in payments" :key="payment.id">
                        <span class="min-w-0"
                            ><b class="block font-medium"
                                >{{ paymentMethods[payment.method] }}, {{ invoiceKinds[payment.kind].toLowerCase() }}</b
                            ><span class="hint block truncate"
                                >{{ dateTime(payment.paid_at)
                                }}{{
                                    payment.recorded_by
                                        ? `, recorded by ${payment.recorded_by}`
                                        : payment.reference
                                          ? `, ${payment.reference}`
                                          : ''
                                }}</span
                            ></span
                        ><b class="num shrink-0 font-semibold">{{ money(payment.amount, payment.currency) }}</b>
                    </li>
                </ul>
            </section>
        </div>
    </div>

    <ProfitSheet v-else-if="view === 'profit' && profit" :trip="trip" :profit="profit" />

    <section v-else class="card max-w-2xl">
        <h2 class="h3 mb-1">Billed to</h2>
        <ul class="rows text-[13px]">
            <li
                v-for="(value, label) in {
                    Name: customer.name,
                    Company: customer.company,
                    GSTIN: customer.gstin,
                    ...(tcs.collects || tcs.is_on ? { PAN: customer.pan } : {}),
                    Phone: customer.phone,
                    Email: customer.email,
                    Address: [customer.address, customer.city, customer.state, customer.country].filter(Boolean).join(', '),
                }"
                :key="label"
            >
                <span class="text-ink3">{{ label }}</span><b class="text-right font-medium" :class="!value && 'text-mut'">{{
                    value || 'Not filled in'
                }}</b>
            </li>
        </ul>
        <p class="hint mt-3">A company name, a GSTIN and the state change what the tax invoice shows.</p>
        <div class="mt-3 flex flex-wrap gap-2">
            <Link v-if="can('customers')" :href="route('customers.show', customer.id)" class="btn btn-ghost btn-sm"
                ><Icon name="user" :size="14" />Open the customer</Link
            ><Link v-if="can('leads') && trip.lead_id" :href="route('leads.show', trip.lead_id)" class="btn btn-ghost btn-sm"
                ><Icon name="target" :size="14" />Open the lead</Link
            ><Link v-if="can('bookings')" :href="route('bookings.show', trip.id)" class="btn btn-ghost btn-sm"
                ><Icon name="briefcase" :size="14" />Open the booking</Link
            >
        </div>
    </section>

    <InvoiceForm v-model:open="box.invoice" :trip="trip" :invoice="picked" :left="summary.uninvoiced" :tcs="tcs" />
    <LedgerForm v-if="checker" v-model:open="box.line" :trip="trip" :tags="tags" />
    <RecordPayment v-model:open="box.record" :invoice="picked" />
    <SendPapers v-model:open="box.send" title="Send papers" :trip="trip" :data="sending" :team="team" url="payments.papers.send" />
    <TripFolder v-model:open="box.folder" :trip="trip" :folder="folder" />
    <Modal v-model:open="box.find" title="Find another trip" width="460px"
        ><LeadPicker source="lookup.trips" placeholder="Customer, trip or number" @pick="(t) => router.visit(route('payments.show', t.id))"
    /></Modal>
</template>
