<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import Note from '@/components/public/Note.vue';
import Sign from '@/components/public/Sign.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Field from '@/components/ui/Field.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { date, dateTime, money, plural } from '@/lib/format';

const props = defineProps({
    invoice: { type: Object, required: true },
    tcs: { type: Object, default: null },
    trip: { type: Object, default: null },
    name: { type: String, default: '' },
    terms: { type: Object, required: true },
    way: { type: String, default: null },
    practice: Boolean,
    bank: { type: Object, default: null },
    told: { type: String, default: null },
    receipts: { type: Array, default: () => [] },
    voucher: { type: String, default: null },
    waiting: Boolean,
});

const isPaid = computed(() => props.invoice.status === 'paid');
const isClosed = computed(() => props.invoice.status === 'cancelled');
const amount = computed(() => money(props.invoice.remaining, props.invoice.currency));

const form = useForm({
    name: props.name ?? '',
    agree: false,
    way: props.way,
    reference: '',
    seen: { amount: props.invoice.remaining, terms: props.terms.version },
    device: {
        screen: `${screen.width}x${screen.height}`,
        timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
        language: navigator.language,
        platform: navigator.userAgentData?.platform ?? navigator.platform,
    },
});
const pay = () =>
    form
        .transform((data) => ({ ...data, seen: { amount: props.invoice.remaining, terms: props.terms.version } }))
        .post(route('public.pay.start', props.invoice.token), { preserveScroll: 'errors' });

const tax = useForm({ pan: '' });
const addPan = () => tax.post(route('public.pay.pan', props.invoice.token), { preserveScroll: true });

// Back from the payment page. The message that the money is in takes a moment.
const tries = ref(0);
let timer = null;
function look() {
    if (!props.waiting || tries.value >= 20) return;
    tries.value++;
    router.reload({ only: ['invoice', 'receipts', 'voucher', 'trip', 'waiting'], onFinish: () => (timer = setTimeout(look, 3000)) });
}
onMounted(() => props.waiting && (timer = setTimeout(look, 2000)));
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <PublicLayout width="520px">
        <section v-if="isPaid" class="card text-center sm:!p-8">
            <span class="tone-green mx-auto flex size-16 items-center justify-center rounded-full"><Icon name="check" :size="34" /></span>
            <h1 class="title mt-4">Payment received</h1>
            <p class="mt-2 text-ink2">
                Thank you{{ name ? `, ${name.split(' ')[0]}` : '' }}. {{ money(invoice.amount, invoice.currency) }} is paid for
                {{ invoice.title }}.
            </p>
            <dl v-for="receipt in receipts" :key="receipt.id" class="rows mt-5 rounded-2xl bg-soft px-4 text-left">
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-ink3">Paid</dt>
                    <dd class="num font-semibold">{{ money(receipt.amount, receipt.currency) }}</dd>
                </div>
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-ink3">How</dt>
                    <dd>{{ receipt.method }}</dd>
                </div>
                <div class="flex justify-between gap-4 py-2.5">
                    <dt class="text-ink3">When</dt>
                    <dd>{{ dateTime(receipt.paid_at) }}</dd>
                </div>
                <div v-if="receipt.reference" class="flex justify-between gap-4 py-2.5">
                    <dt class="shrink-0 text-ink3">Reference</dt>
                    <dd class="text-right break-all">{{ receipt.reference }}</dd>
                </div>
            </dl>
            <div class="mt-6 flex flex-col gap-2.5">
                <a v-if="trip?.url" :href="trip.url" class="btn btn-cta btn-lg">Open your trip page</a
                ><a v-if="voucher" :href="voucher" target="_blank" class="btn btn-ghost btn-lg"
                    ><Icon name="download" :size="18" />Save the receipt</a
                >
            </div>
        </section>

        <section v-else-if="isClosed" class="card text-center sm:!p-8">
            <h1 class="title">This invoice was cancelled</h1>
            <p class="mt-2 text-ink2">There is nothing to pay here. Please write to us if you expected something else.</p>
        </section>

        <section v-else-if="waiting" class="card text-center sm:!p-8" aria-live="polite">
            <span class="mx-auto block size-12 animate-spin rounded-full border-4 border-g100 border-t-g500" />
            <h1 class="title mt-5">Checking your payment</h1>
            <p class="mt-2 text-ink2">
                {{
                    tries < 20
                        ? 'This takes a few seconds. Please keep this page open.'
                        : 'This takes longer than usual. We send you a receipt as soon as the money is in. You do not need to pay again.'
                }}
            </p>
        </section>

        <form v-else class="card !p-0" @submit.prevent="pay">
            <header class="deep rounded-t-[20px] px-6 py-6 text-center">
                <p class="text-[13px] text-g200">{{ invoice.title }}</p>
                <h1 class="num mt-1 text-[38px] leading-tight font-semibold">{{ amount }}</h1>
                <p v-if="invoice.remaining !== invoice.amount" class="text-[13px] text-g200">
                    Left to pay of {{ money(invoice.amount, invoice.currency) }}
                </p>
            </header>
            <div class="flex flex-col gap-6 px-5 py-5 sm:px-7 sm:py-6">
                <Note v-if="told" tone="blue" icon="clock" title="You told us you paid"
                    >We are checking our bank account. You get a receipt when it is there.</Note
                >
                <dl class="rows">
                    <div class="flex justify-between gap-4 py-2.5">
                        <dt class="text-ink3">Invoice</dt>
                        <dd class="num font-medium">{{ invoice.number }}</dd>
                    </div>
                    <div v-if="trip" class="flex justify-between gap-4 py-2.5">
                        <dt class="shrink-0 text-ink3">Trip</dt>
                        <dd class="text-right font-medium">
                            {{ trip.title
                            }}<span class="hint block"
                                >{{ date(trip.starts_on) }}, {{ trip.duration }}, {{ plural(trip.people, 'traveller') }}</span
                            >
                        </dd>
                    </div>
                    <div v-if="invoice.due_on" class="flex justify-between gap-4 py-2.5">
                        <dt class="text-ink3">Due by</dt>
                        <dd class="font-medium" :class="{ 'text-red': invoice.status === 'overdue' }">{{ date(invoice.due_on) }}</dd>
                    </div>
                    <template v-if="tcs">
                        <div class="flex justify-between gap-4 py-2.5">
                            <dt class="text-ink3">For the trip</dt>
                            <dd class="num font-medium">{{ money(tcs.price, invoice.currency) }}</dd>
                        </div>
                        <div class="flex justify-between gap-4 py-2.5">
                            <dt class="text-ink3">TCS, {{ tcs.rate }}</dt>
                            <dd class="num font-medium">{{ money(tcs.amount, invoice.currency) }}</dd>
                        </div>
                    </template>
                </dl>
                <p v-if="tcs" class="hint -mt-4">
                    TCS is income tax that we pay to the government in your name. It counts when you file your income tax return.
                </p>
                <section v-if="tcs?.with_pan" class="rounded-2xl border border-line px-4 py-3.5">
                    <h2 class="h3">Pay less TCS with your PAN</h2>
                    <p class="hint">We don't have your PAN, so the rate is {{ tcs.rate }}. With it the rate is {{ tcs.with_pan }}.</p>
                    <div class="mt-2.5 flex items-start gap-2">
                        <Field v-slot="{ id, invalid }" class="flex-1" label="Your PAN" :error="tax.errors.pan"
                            ><input
                                :id="id"
                                v-model.trim="tax.pan"
                                class="input uppercase"
                                maxlength="10"
                                autocomplete="off"
                                placeholder="AAAAA0000A"
                                :aria-invalid="invalid"
                                @keydown.enter.prevent="addPan" /></Field
                        ><button type="button" class="btn btn-ghost mt-[25px]" :disabled="tax.processing || !tax.pan" @click="addPan">
                            Add
                        </button>
                    </div>
                    <p v-if="tax.errors.form" class="error mt-1.5" role="alert">{{ tax.errors.form }}</p>
                </section>

                <section v-if="way">
                    <h2 class="h3 mb-2">Terms and cancellation</h2>
                    <ol
                        class="scroll-thin max-h-56 list-decimal overflow-y-auto rounded-2xl bg-soft py-3.5 pr-4 pl-9 text-[13.5px] text-ink2"
                        tabindex="0"
                    >
                        <li v-for="(line, i) in terms.lines" :key="i" class="mb-1.5 last:mb-0">{{ line }}</li>
                    </ol>
                    <p class="hint mt-1.5">Version {{ terms.version }}. We keep a copy of what you agree to.</p>
                </section>

                <section v-if="way === 'transfer'">
                    <h2 class="h3 mb-2">Send the money to this account</h2>
                    <dl class="rows rounded-2xl border border-line px-4">
                        <div v-for="(value, label) in bank" :key="label" class="flex items-center justify-between gap-3 py-2">
                            <dt class="shrink-0 text-ink3">{{ label }}</dt>
                            <dd class="flex min-w-0 items-center gap-1.5">
                                <span class="text-right font-medium break-words">{{ value }}</span><CopyButton
                                    v-if="['Account number', 'IFSC'].includes(label)"
                                    :text="String(value)"
                                    class="btn btn-icon text-mut hover:text-brand"
                                    ><span class="sr-only">Copy the {{ label.toLowerCase() }}</span></CopyButton
                                >
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-3 py-2">
                            <dt class="shrink-0 text-ink3">Write as reference</dt>
                            <dd class="flex items-center gap-1.5">
                                <b class="num">{{ invoice.number }}</b><CopyButton
                                    :text="invoice.number"
                                    class="btn btn-icon text-mut hover:text-brand"
                                    ><span class="sr-only">Copy the reference</span></CopyButton
                                >
                            </dd>
                        </div>
                    </dl>
                    <Field
                        v-slot="{ id, invalid }"
                        label="Transfer number from your bank"
                        class="mt-4"
                        optional
                        hint="Also called UTR. It helps us find your payment."
                        :error="form.errors.reference"
                        ><input :id="id" v-model="form.reference" class="input" maxlength="60" :aria-invalid="invalid"
                    /></Field>
                </section>

                <Sign v-if="way" v-model:name="form.name" v-model:agree="form.agree" :errors="form.errors"
                    >I agree to the terms and the cancellation policy above, and to this payment of
                    <b class="whitespace-nowrap">{{ amount }}</b>.</Sign
                >
                <p v-if="form.errors.form" class="error" role="alert">{{ form.errors.form }}</p>

                <div v-if="way === 'gateway'">
                    <button type="submit" class="btn btn-cta btn-lg w-full" :disabled="form.processing">
                        <Icon name="lock" :size="17" />{{ form.processing ? 'Opening…' : `Pay ${amount}` }}
                    </button>
                    <p class="hint mt-2.5 text-center">
                        {{
                            practice
                                ? 'Practice mode. No real money moves.'
                                : 'You choose UPI, card or net banking on the next page. We never see your card number.'
                        }}
                    </p>
                </div>
                <button v-else-if="way === 'transfer'" type="submit" class="btn btn-cta btn-lg w-full" :disabled="form.processing">
                    {{ form.processing ? 'Sending…' : 'I have sent the money' }}
                </button>
                <Note v-else tone="amber" icon="phone" title="Online payment is not open yet"
                    >Please call or write to us, and we tell you how to pay.</Note
                >
            </div>
        </form>
    </PublicLayout>
</template>
