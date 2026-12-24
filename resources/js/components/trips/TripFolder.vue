<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Bubble from '@/components/chat/Bubble.vue';
import Empty from '@/components/ui/Empty.vue';
import Modal from '@/components/ui/Modal.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { date, dateTime, money } from '@/lib/format';
import { eventKinds, paymentMethods } from '@/lib/words';

/** Payments, chat, plan and history of a trip without leaving the page. */
defineProps({ trip: { type: Object, required: true }, folder: { type: Object, default: null } });
const open = defineModel('open', { type: Boolean, default: false });
const tab = ref('money');
watch(open, (isOpen) => isOpen && router.reload({ only: ['folder'] }));
const tabs = computed(() => ({ money: 'Payments', messages: 'Conversation', itinerary: 'Itinerary', events: 'Timeline' }));
</script>

<template>
    <Modal v-model:open="open" side title="Trip file" :sub="`${trip.title}, ${trip.ref}`" width="560px">
        <nav class="mb-4 flex gap-1.5 overflow-x-auto">
            <button v-for="(label, key) in tabs" :key="key" type="button" class="chip" :class="{ on: tab === key }" @click="tab = key">
                {{ label }}
            </button>
        </nav>
        <p v-if="!folder" class="hint">Loading…</p>
        <Empty v-else-if="folder[tab] === null" small icon="lock" title="Your role cannot open this" text="Ask the owner if you need it." />
        <template v-else-if="tab === 'money'">
            <dl class="mb-4 grid grid-cols-3 gap-2 text-center">
                <div class="panel">
                    <dt class="hint">To pay in total</dt>
                    <dd class="num font-semibold">{{ money(folder.money.charged, trip.currency) }}</dd>
                    <dd v-if="folder.money.tcs" class="hint">with {{ money(folder.money.tcs, trip.currency) }} TCS</dd>
                </div>
                <div class="panel">
                    <dt class="hint">Paid</dt>
                    <dd class="num font-semibold text-brand">{{ money(folder.money.paid, trip.currency) }}</dd>
                </div>
                <div class="panel">
                    <dt class="hint">To come</dt>
                    <dd class="num font-semibold">{{ money(folder.money.balance, trip.currency) }}</dd>
                </div>
            </dl>
            <ul class="rows text-[13px]">
                <li v-for="i in folder.money.invoices" :key="i.id">
                    <span
                        ><b class="block font-medium">{{ i.title }}</b
                        ><span class="hint">{{ i.number }}{{ i.due_on ? `, due ${date(i.due_on)}` : '' }}</span></span
                    ><span class="flex items-center gap-2"
                        ><b class="num">{{ money(i.amount, i.currency) }}</b
                        ><StatusBadge set="invoiceStatus" :value="i.status"
                    /></span>
                </li>
            </ul>
            <h3 class="h3 mt-5 mb-1">Received</h3>
            <ul class="rows text-[13px]">
                <li v-for="p in folder.money.payments" :key="p.id">
                    <span
                        ><b class="block font-medium">{{ paymentMethods[p.method] ?? p.method }}</b
                        ><span class="hint">{{ dateTime(p.paid_at) }}{{ p.reference ? `, ${p.reference}` : '' }}</span></span
                    ><b class="num">{{ money(p.amount, p.currency) }}</b>
                </li>
            </ul>
            <p v-if="!folder.money.payments.length" class="hint">Nothing yet.</p>
            <Link :href="route('payments.show', trip.id)" class="btn btn-ghost btn-sm mt-4 w-full">Open payments</Link>
        </template>
        <template v-else-if="tab === 'messages'"
            ><Empty v-if="!folder.messages.length" small icon="message" title="No messages yet" />
            <div v-else class="flex flex-col gap-3 rounded-2xl bg-page p-3">
                <Bubble v-for="m in folder.messages" :key="m.id" :message="m" :name="trip.customer_name" /></div
        ></template>
        <template v-else-if="tab === 'itinerary'"
            ><Empty
                v-if="!folder.itinerary.version"
                small
                icon="map-pin"
                title="No itinerary on this trip"
                text="It was booked without a plan."
            /><template v-else
                ><div class="panel mb-3 flex items-center justify-between gap-3">
                    <span
                        ><b class="block">{{ folder.itinerary.version.title }}</b
                        ><span class="hint"
                            >Version {{ folder.itinerary.version.number
                            }}{{
                                folder.itinerary.signed_at
                                    ? `, signed by ${folder.itinerary.signed_by} on ${date(folder.itinerary.signed_at)}`
                                    : ', not signed yet'
                            }}</span
                        ></span
                    ><Link :href="route('itineraries.show', folder.itinerary.version.id)" class="btn btn-ghost btn-sm">Open</Link>
                </div>
                <ol class="flex flex-col gap-2 text-[13px]">
                    <li v-for="(day, i) in folder.itinerary.days" :key="i" class="flex gap-3">
                        <b class="w-12 shrink-0 text-ink3">Day {{ i + 1 }}</b
                        ><span>{{ day.title }}</span>
                    </li>
                </ol></template
            ></template
        >
        <template v-else
            ><Empty v-if="!folder.events.length" small icon="clock" title="Nothing yet" />
            <ul v-else class="flex flex-col gap-3.5 text-[13px]">
                <li v-for="e in folder.events" :key="e.id" class="flex gap-3">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-g50 text-brand"
                        ><Icon :name="eventKinds[e.kind]?.icon ?? 'flag'" :size="15" /></span
                    ><span class="min-w-0"
                        ><b class="block">{{ e.title }}</b
                        ><span v-if="e.body" class="block whitespace-pre-line text-ink2">{{ e.body }}</span
                        ><span class="hint">{{ dateTime(e.at) }}{{ e.by ? `, ${e.by}` : '' }}</span></span
                    >
                </li>
            </ul></template
        >
    </Modal>
</template>
