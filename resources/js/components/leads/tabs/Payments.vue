<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmBooking from '@/components/bookings/ConfirmBooking.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Empty from '@/components/ui/Empty.vue';
import Stat from '@/components/ui/Stat.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can, MAKE } from '@/lib/access';
import { date, dateTime, money } from '@/lib/format';
import { paymentMethods } from '@/lib/words';

defineProps({ lead: { type: Object, required: true }, data: { type: Object, required: true } });
const confirming = ref(false);
const send = (id) => router.post(route('payments.invoices.send', id), {}, { preserveScroll: true });
</script>

<template>
    <div class="flex flex-col gap-4">
        <div v-if="data.summary" class="grid gap-3 sm:grid-cols-3">
            <Stat
                label="To pay in total"
                :value="money(data.summary.charged)"
                :text="data.summary.tcs ? `with ${money(data.summary.tcs)} TCS` : ''"
                icon="receipt"
            /><Stat label="Paid" :value="money(data.summary.paid)" icon="circle-check" tone="green" /><Stat
                label="Still to come"
                :value="money(data.summary.balance)"
                :text="data.summary.overdue ? `${money(data.summary.overdue)} is overdue` : ''"
                text-tone="!text-red"
                icon="clock"
                tone="amber"
            />
        </div>
        <section class="card">
            <header class="mb-2 flex items-center justify-between">
                <h2 class="h3">Invoices</h2>
                <Link v-if="lead.trip" :href="route('payments.show', lead.trip.id)" class="btn btn-ghost btn-sm">Open payments</Link>
            </header>
            <Empty
                v-if="!data.invoices.length"
                small
                icon="receipt"
                title="No invoice yet"
                text="They are made for you when the booking is confirmed."
                ><button v-if="data.proposal && can('leads', MAKE)" type="button" class="btn btn-cta btn-sm" @click="confirming = true">
                    Confirm the booking
                </button></Empty
            >
            <ul v-else class="rows">
                <li v-for="i in data.invoices" :key="i.id" class="flex-wrap">
                    <span class="min-w-[180px]"
                        ><span class="block font-medium">{{ i.title }}</span
                        ><span class="hint">{{ i.number }}{{ i.due_on ? `, due ${date(i.due_on)}` : '' }}</span></span
                    ><span class="flex flex-wrap items-center gap-2"
                        ><b class="num">{{ money(i.amount, i.currency) }}</b
                        ><StatusBadge set="invoiceStatus" :value="i.status" /><template v-if="!['paid', 'cancelled'].includes(i.status)"
                            ><CopyButton :text="i.page" class="btn btn-ghost btn-sm" message="The payment link is copied.">Link</CopyButton
                            ><button v-if="can('payments', MAKE)" type="button" class="btn btn-soft btn-sm" @click="send(i.id)">
                                <Icon name="send" :size="14" />{{ i.sent_at ? 'Send again' : 'Send' }}
                            </button></template
                        ></span
                    >
                </li>
            </ul>
        </section>
        <section v-if="data.payments.length" class="card">
            <h2 class="h3 mb-1">Money received</h2>
            <ul class="rows">
                <li v-for="p in data.payments" :key="p.id">
                    <span
                        ><span class="block font-medium">{{ paymentMethods[p.method] ?? p.method }}</span
                        ><span class="hint"
                            >{{ dateTime(p.paid_at) }}, for {{ p.invoice }}{{ p.reference ? `, ${p.reference}` : '' }}</span
                        ></span
                    ><b class="num">{{ money(p.amount, p.currency) }}</b>
                </li>
            </ul>
        </section>
        <ConfirmBooking v-if="data.proposal" v-model:open="confirming" :lead="lead" :proposal="data.proposal" />
    </div>
</template>
