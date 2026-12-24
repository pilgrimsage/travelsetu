<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Paper from '@/components/itineraries/Paper.vue';
import Note from '@/components/public/Note.vue';
import Sign from '@/components/public/Sign.vue';
import TripDoor from '@/components/public/TripDoor.vue';
import TripPapers from '@/components/public/TripPapers.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { date, daysUntil, longDate, plural } from '@/lib/format';
import { itemKinds } from '@/lib/words';

const props = defineProps({
    token: { type: String, required: true },
    preview: Boolean,
    trip: { type: Object, default: null },
    looks: { type: Object, default: null },
});

const tab = ref('home');
const toSend = computed(
    () =>
        props.trip?.travellers.flatMap((t) => t.documents.filter((d) => d.status === 'rejected' || (d.required && d.status === 'missing')))
            .length ?? 0,
);
const toPay = computed(() => props.trip?.invoices.filter((i) => i.url) ?? []);
const toSign = computed(() => Boolean(props.trip?.itinerary) && !props.trip.signed);
const tabs = computed(() => [
    { key: 'home', label: 'Your trip' },
    ...(props.trip.itinerary ? [{ key: 'plan', label: 'Plan', count: toSign.value ? 1 : 0 }] : []),
    ...(props.trip.travellers.length ? [{ key: 'papers', label: 'Documents', count: toSend.value }] : []),
    { key: 'money', label: 'Payments', count: toPay.value.length },
    { key: 'files', label: 'Tickets' },
]);
const daysLeft = computed(() => daysUntil(props.trip.starts_on));
const countdown = computed(() =>
    daysLeft.value > 1
        ? `${daysLeft.value} days to go`
        : daysLeft.value === 1
          ? 'Tomorrow'
          : daysUntil(props.trip.ends_on) >= 0
            ? 'Have a great trip'
            : 'Welcome back',
);
function show(key) {
    tab.value = key;
    window.scrollTo({ top: 0 });
}

const signature = useForm({ name: '', agree: false });
const sign = () => signature.post(route('public.trip.sign', props.token), { preserveScroll: true });
const change = useForm({ text: '' });
const asking = ref(false);
const ask = () =>
    change.post(route('public.trip.change', props.token), {
        preserveScroll: true,
        onSuccess: () => ((asking.value = false), change.reset()),
    });
</script>

<template>
    <PublicLayout
        :width="tab === 'plan' ? '860px' : '680px'"
        :preview="preview ? 'This is what your traveller sees. Buttons work only for them.' : ''"
    >
        <TripDoor v-if="!trip" :token="token" />
        <template v-else>
            <header class="deep rounded-3xl px-6 py-7 sm:px-8">
                <p class="text-[13px] text-g200">{{ trip.ref }}</p>
                <h1 class="mt-1 font-serif text-[34px] leading-[1.08]">{{ trip.title }}</h1>
                <p class="mt-2 text-[15px]">{{ date(trip.starts_on) }} to {{ date(trip.ends_on) }}</p>
                <p class="text-[13.5px] text-g200">{{ trip.duration }}, {{ plural(trip.people, 'traveller') }}</p>
                <p class="mt-4 inline-flex items-center gap-2 rounded-full bg-white/15 px-3.5 py-1.5 text-[13.5px] font-medium">
                    <Icon name="plane" :size="16" />{{ countdown }}
                </p>
            </header>

            <nav class="scroll-thin -mx-4 mt-4 flex gap-1 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0" aria-label="Parts of your trip">
                <button
                    v-for="item in tabs"
                    :key="item.key"
                    type="button"
                    class="tab-pill !text-[14px]"
                    :class="{ on: tab === item.key }"
                    :aria-current="tab === item.key ? 'true' : undefined"
                    @click="show(item.key)"
                >
                    {{ item.label }}<span v-if="item.count" class="tab-count">{{ item.count }}</span>
                </button>
            </nav>

            <div v-if="tab === 'home'" class="mt-4 flex flex-col gap-4">
                <section v-if="toSend || toSign || toPay.length" class="card">
                    <h2 class="text-[17px] font-semibold">What we need from you</h2>
                    <ul class="rows mt-2">
                        <li v-if="toSign" class="flex items-center gap-3 py-3">
                            <Icon name="pencil" :size="19" class="shrink-0 text-coral" /><span class="flex-1"
                                >Read your plan and sign it</span
                            ><button type="button" class="btn btn-solid" @click="show('plan')">Sign</button>
                        </li>
                        <li v-if="toSend" class="flex items-start gap-3 py-3">
                            <Icon name="id" :size="19" class="mt-1 shrink-0 text-coral" />
                            <div class="min-w-0 flex-1">
                                Send {{ plural(toSend, 'document') }}
                                <p class="hint">{{ trip.missing.join('. ') }}</p>
                            </div>
                            <button type="button" class="btn btn-solid" @click="show('papers')">Send</button>
                        </li>
                        <li v-for="invoice in toPay" :key="invoice.number" class="flex items-center gap-3 py-3">
                            <Icon name="credit-card" :size="19" class="shrink-0 text-coral" />
                            <div class="min-w-0 flex-1">
                                {{ invoice.title }}, <b class="num">{{ invoice.amount }}</b>
                                <p v-if="invoice.due_on" class="hint">Due on {{ date(invoice.due_on) }}</p>
                            </div>
                            <a :href="invoice.url" class="btn btn-cta">Pay</a>
                        </li>
                    </ul>
                </section>
                <Note v-else icon="circle-check" title="You are all set">We have everything we need from you.</Note>

                <section class="card">
                    <h2 class="text-[17px] font-semibold">Your bookings</h2>
                    <ul v-if="trip.bookings.length" class="rows mt-2">
                        <li v-for="(booking, i) in trip.bookings" :key="i" class="flex items-center gap-3 py-3">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-g50 text-brand"
                                ><Icon :name="itemKinds[booking.kind]?.icon ?? 'briefcase'" :size="19"
                            /></span>
                            <div class="min-w-0 flex-1">
                                <b class="block font-semibold">{{ booking.name }}</b>
                                <p class="hint">
                                    {{
                                        [booking.date && longDate(booking.date), booking.reference && `Reference ${booking.reference}`]
                                            .filter(Boolean)
                                            .join('. ')
                                    }}
                                </p>
                            </div>
                            <span class="badge" :class="booking.status === 'Booked' ? 'tone-green' : 'tone-amber'">{{
                                booking.status
                            }}</span>
                        </li>
                    </ul>
                    <p v-else class="hint mt-2">Your hotels and transport show here as we book them.</p>
                </section>

                <section class="card">
                    <h2 class="text-[17px] font-semibold">Need help?</h2>
                    <p class="mt-1 text-ink2">
                        {{ trip.contact.name ? `${trip.contact.name} looks after your trip.` : 'We are here for you.' }}
                    </p>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <a v-if="trip.contact.phone" :href="`tel:${trip.contact.phone.replace(/[^\d+]/g, '')}`" class="btn btn-soft"
                            ><Icon name="phone" :size="17" />{{ trip.contact.phone }}</a
                        ><button type="button" class="btn btn-ghost" :disabled="preview" @click="asking = true">
                            <Icon name="message" :size="17" />Ask for a change
                        </button>
                    </div>
                    <template v-if="trip.emergency_contacts?.length"
                        ><h3 class="eyebrow mt-5">In an emergency</h3>
                        <ul class="rows mt-1">
                            <li v-for="contact in trip.emergency_contacts" :key="contact.name" class="flex justify-between gap-4 py-2.5">
                                <span>{{ contact.name }}</span><a
                                    :href="`tel:${contact.phone.replace(/[^\d+]/g, '')}`"
                                    class="link num shrink-0"
                                    >{{ contact.phone }}</a
                                >
                            </li>
                        </ul></template
                    >
                </section>
            </div>

            <div v-else-if="tab === 'plan'" class="mt-4 flex flex-col gap-4">
                <Note v-if="trip.signed" icon="circle-check" title="You signed this plan"
                    >{{ trip.signed.name }}, {{ date(trip.signed.at) }}.</Note
                >
                <Paper :doc="trip.itinerary" :look="looks[trip.itinerary.design] ?? looks.journal" />
                <section v-if="toSign" class="card">
                    <h2 class="text-[17px] font-semibold">Sign your plan</h2>
                    <p class="mb-4 text-ink2">So we both know what is booked.</p>
                    <form class="flex flex-col gap-4" @submit.prevent="sign">
                        <Sign v-model:name="signature.name" v-model:agree="signature.agree" :errors="signature.errors"
                            >This is the plan I agreed to. The dates and the names are right.</Sign
                        ><button type="submit" class="btn btn-cta btn-lg sm:self-start" :disabled="preview || signature.processing">
                            {{ signature.processing ? 'Saving…' : 'Sign the plan' }}
                        </button>
                    </form>
                </section>
                <p class="text-center">
                    <a :href="trip.itinerary_pdf" target="_blank" class="btn btn-ghost"><Icon name="download" :size="17" />Save as PDF</a>
                </p>
            </div>

            <div v-else-if="tab === 'papers'" class="mt-4">
                <TripPapers :token="token" :travellers="trip.travellers" :locked="preview" />
            </div>

            <div v-else-if="tab === 'money'" class="mt-4 flex flex-col gap-4">
                <section class="card grid grid-cols-3 gap-3">
                    <div>
                        <p class="eyebrow">Total</p>
                        <p class="num mt-0.5 text-[17px] font-semibold">{{ trip.money.total }}</p>
                    </div>
                    <div>
                        <p class="eyebrow">Paid</p>
                        <p class="num mt-0.5 text-[17px] font-semibold text-brand">{{ trip.money.paid }}</p>
                    </div>
                    <div>
                        <p class="eyebrow">Left</p>
                        <p class="num mt-0.5 text-[17px] font-semibold">{{ trip.money.left ?? 'Nothing' }}</p>
                    </div>
                    <p v-if="trip.money.tcs" class="hint col-span-3">
                        {{ trip.money.tcs }} of the total is TCS, income tax that we pay to the government in your name. It counts when you
                        file your income tax return.
                    </p>
                </section>
                <section class="card">
                    <h2 class="text-[17px] font-semibold">Invoices</h2>
                    <ul v-if="trip.invoices.length" class="rows mt-1">
                        <li v-for="invoice in trip.invoices" :key="invoice.number" class="flex items-center gap-3 py-3">
                            <div class="min-w-0 flex-1">
                                <b class="font-semibold">{{ invoice.title }}</b>
                                <p class="hint num">
                                    {{ invoice.number
                                    }}<template v-if="invoice.due_on && invoice.url">, due on {{ date(invoice.due_on) }}</template>
                                </p>
                            </div>
                            <b class="num">{{ invoice.amount }}</b><a v-if="invoice.url" :href="invoice.url" class="btn btn-cta">Pay</a
                            ><StatusBadge v-else set="invoiceStatus" :value="invoice.status" />
                        </li>
                    </ul>
                    <p v-else class="hint mt-1">There is nothing to pay right now.</p>
                </section>
                <section v-if="trip.papers.length" class="card">
                    <h2 class="text-[17px] font-semibold">Vouchers and receipts</h2>
                    <ul class="rows mt-1">
                        <li v-for="paper in trip.papers" :key="paper.id">
                            <a :href="paper.url" target="_blank" class="flex w-full items-center gap-3 py-3 hover:text-brand"
                                ><Icon name="file-invoice" :size="19" class="shrink-0 text-g500" /><span class="flex-1"
                                    >{{ paper.name }}<span class="hint num block">{{ paper.number }}</span></span
                                ><Icon name="download" :size="17" class="text-mut"
                            /></a>
                        </li>
                    </ul>
                </section>
            </div>

            <div v-else class="mt-4">
                <section class="card">
                    <h2 class="text-[17px] font-semibold">Tickets and vouchers</h2>
                    <ul v-if="trip.files.length" class="rows mt-1">
                        <li v-for="file in trip.files" :key="file.id">
                            <a :href="file.url" target="_blank" class="flex w-full items-center gap-3 py-3 hover:text-brand"
                                ><Icon name="ticket" :size="19" class="shrink-0 text-g500" /><span class="min-w-0 flex-1 break-words">{{
                                    file.name
                                }}</span
                                ><Icon name="download" :size="17" class="text-mut"
                            /></a>
                        </li>
                    </ul>
                    <p v-else class="hint mt-1">Your tickets show here when your travel pack is ready, a few days before you leave.</p>
                </section>
            </div>
        </template>

        <Modal v-model:open="asking" title="Ask for a change" sub="We write back with what is possible and what it costs.">
            <form id="ask" @submit.prevent="ask">
                <Field v-slot="{ id, invalid }" label="Your message" :error="change.errors.text">
                    <textarea :id="id" v-model="change.text" class="input" rows="5" maxlength="1000" :aria-invalid="invalid" />
                </Field>
            </form>
            <template #foot
                ><button type="button" class="btn btn-ghost" @click="asking = false">Cancel</button
                ><button type="submit" form="ask" class="btn btn-solid" :disabled="change.processing">
                    {{ change.processing ? 'Sending…' : 'Send' }}
                </button></template
            >
        </Modal>
    </PublicLayout>
</template>
