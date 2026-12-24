<script setup>
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PlanCards from '@/components/billing/PlanCards.vue';
import Usage from '@/components/billing/Usage.vue';
import Badge from '@/components/ui/Badge.vue';
import Empty from '@/components/ui/Empty.vue';
import PageHead from '@/components/ui/PageHead.vue';
import { can } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { confirmPassword } from '@/lib/password';
import { date, daysUntil, money, plural } from '@/lib/format';

const props = defineProps({
    desk: { type: Object, required: true },
    invoices: { type: Array, required: true },
    owner: { type: Object, default: null },
});
const busy = ref(false);
const plan = computed(() => props.desk.plans.find((p) => p.current));
const sub = computed(() => props.desk.subscription);
const pay = (code, cycle) =>
    router.post(
        route('billing.checkout'),
        { plan: code, cycle },
        { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) },
    );
const cancel = async (value) => {
    if (
        !value ||
        (await ask('Cancel your plan?', {
            text: `Everything works until ${date(sub.value.ends_at)}. After that you can still sign in, see your bills and start again. Your data stays.`,
            action: 'Cancel the plan',
            danger: true,
        }))
    )
        router.post(route('billing.cancel'), { cancel: value }, { preserveScroll: true, preserveState: true });
};
const takeData = async () => (await confirmPassword()) && (location.href = route('billing.data'));
const states = {
    trial: ['Free trial', 'amber'],
    active: ['Active', 'green'],
    past_due: ['Payment is late', 'red'],
    suspended: ['Paused', 'red'],
    cancelled: ['Ended', 'gray'],
};
const line = computed(() => {
    const { status, ends_at: end, cancels } = sub.value;
    if (status === 'trial')
        return end
            ? `Everything is open for ${plural(Math.max(0, daysUntil(end)), 'more day')}, until ${date(end)}.`
            : 'Everything is open.';
    if (status === 'active')
        return cancels ? `Your plan ends on ${date(end)} and will not renew.` : `The next bill is due on ${date(end)}.`;

    return sub.value.reason ?? 'Pay the open bill to continue. Your data is safe.';
});
</script>

<template>
    <PageHead title="Plan and billing" sub="What you pay for TravelSetu, and your bills." />

    <section class="card mb-3 flex flex-wrap items-center gap-x-8 gap-y-4">
        <div class="min-w-0 flex-1 basis-64">
            <p class="flex flex-wrap items-center gap-2">
                <b class="font-serif text-[24px] font-normal">{{ plan?.name }}</b><Badge :tone="states[sub.status][1]">{{
                    states[sub.status][0]
                }}</Badge>
            </p>
            <p class="sub mt-1">{{ line }}</p>
        </div>
        <p v-if="sub.status !== 'trial'" class="text-right">
            <b class="text-[20px] font-semibold">{{ money(sub.amount, plan?.currency) }}</b><span class="hint block">{{
                sub.cycle === 'yearly' ? 'a year' : 'a month'
            }}</span>
        </p>
        <div v-if="$page.props.auth.isOwner" class="flex gap-2">
            <a v-if="desk.open_invoice?.url && !sub.locked" :href="desk.open_invoice.url" class="btn btn-cta"
                >Pay {{ money(desk.open_invoice.amount, desk.open_invoice.currency)
                }}{{ desk.open_invoice.plan === plan?.name ? '' : ` for ${desk.open_invoice.plan}` }}</a
            ><button v-if="sub.status === 'active' && !sub.cancels" type="button" class="btn btn-plain" @click="cancel(true)">
                Cancel plan</button
            ><button v-if="sub.cancels" type="button" class="btn btn-solid" @click="cancel(false)">Keep my plan</button>
        </div>
        <p v-else class="hint basis-full">Only the owner{{ owner ? `, ${owner.name},` : '' }} can change or pay the plan.</p>
    </section>

    <div class="grid items-start gap-3 xl:grid-cols-[minmax(0,1fr)_280px]">
        <PlanCards
            :plans="desk.plans"
            :subscription="sub"
            :tax-percent="desk.tax_percent"
            :disabled="!$page.props.auth.isOwner || sub.locked"
            :busy="busy"
            @pick="(chosen, cycle) => pay(chosen.code, cycle)"
        />
        <aside class="card">
            <h2 class="h3 mb-3">What you use</h2>
            <Usage :usage="desk.usage" />
        </aside>
    </div>

    <section v-if="can('settings')" class="card card-flush mt-3">
        <h2 class="h3 p-5">Bills</h2>
        <div v-if="invoices.length" class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Bill</th>
                        <th class="max-sm:hidden">Plan</th>
                        <th class="max-sm:hidden">Period</th>
                        <th class="right">Amount</th>
                        <th class="max-sm:hidden">Status</th>
                        <th class="stay"><span class="sr-only">Open</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="bill in invoices" :key="bill.id">
                        <td class="num whitespace-nowrap">
                            {{ bill.number
                            }}<span class="hint block sm:hidden"
                                >{{ bill.plan }}, {{ date(bill.from) }}{{ bill.status === 'paid' ? '' : ', not paid' }}</span
                            >
                        </td>
                        <td class="max-sm:hidden">
                            {{ bill.plan }}<span class="hint block">{{ bill.cycle === 'yearly' ? 'One year' : 'One month' }}</span>
                        </td>
                        <td class="whitespace-nowrap max-sm:hidden">{{ date(bill.from) }} to {{ date(bill.to) }}</td>
                        <td class="right num">{{ money(bill.amount, bill.currency) }}</td>
                        <td class="max-sm:hidden">
                            <Badge :tone="bill.status === 'paid' ? 'green' : 'amber'">{{ bill.status === 'paid' ? 'Paid' : 'Open' }}</Badge>
                        </td>
                        <td class="stay">
                            <a :href="route('billing.invoice', bill.id)" target="_blank" class="btn btn-plain btn-sm"
                                ><Icon name="download" :size="15" /><span class="max-sm:sr-only">PDF</span></a
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Empty v-else small icon="receipt" title="No bills yet" text="Your first bill shows up here when you choose a plan." />
    </section>

    <section v-if="$page.props.auth.isOwner" class="card mt-3 flex flex-wrap items-center gap-4">
        <div class="min-w-0 flex-1 basis-64">
            <h2 class="h3">Your data</h2>
            <p class="sub">
                Your leads, customers, trips, payments and messages as sheets in one zip file. It is yours, with or without a plan.
            </p>
        </div>
        <button type="button" class="btn btn-ghost" @click="takeData"><Icon name="download" :size="16" />Download everything</button>
    </section>
</template>
