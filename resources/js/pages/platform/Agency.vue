<script setup>
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Stat from '@/components/ui/Stat.vue';
import PlatformLayout from '@/layouts/PlatformLayout.vue';
import { ask } from '@/lib/confirm';
import { addDays, ago, date, dayKey, money, number, today } from '@/lib/format';
import { states } from '@/lib/platform';

defineOptions({ layout: PlatformLayout });
const props = defineProps({ account: { type: Object, required: true }, plans: { type: Array, required: true } });
const works = computed(() => ['trial', 'active', 'past_due'].includes(props.account.status));
const pays = computed(() => ['active', 'past_due'].includes(props.account.status));

const planning = ref(false);
const plan = useForm({ plan_id: props.account.plan_id });
const movePlan = () =>
    plan.patch(route('platform.agencies.update', props.account.id), { preserveScroll: true, onSuccess: () => (planning.value = false) });

const extending = ref(false);
const trial = useForm({ trial_until: '' });
const extend = () => (
    (trial.trial_until = addDays(
        props.account.trial_ends_at && dayKey(props.account.trial_ends_at) > today() ? dayKey(props.account.trial_ends_at) : today(),
        7,
    )),
    trial.clearErrors(),
    (extending.value = true)
);
const saveTrial = () =>
    trial.patch(route('platform.agencies.update', props.account.id), { preserveScroll: true, onSuccess: () => (extending.value = false) });

const pausing = ref(false);
const pause = useForm({ reason: '' });
const savePause = () =>
    pause.post(route('platform.agencies.suspend', props.account.id), {
        preserveScroll: true,
        onSuccess: () => ((pausing.value = false), pause.reset()),
    });
async function open() {
    if (await ask(`Let ${props.account.name} work again?`, { action: 'Open it again' }))
        router.post(route('platform.agencies.activate', props.account.id), {}, { preserveScroll: true });
}
const looks = { connected: ['Connected', 'green'], sandbox: ['Practice', 'amber'], error: ['Needs attention', 'red'] };
</script>

<template>
    <Head :title="account.name" />
    <PageHead
        :title="account.name"
        :sub="[account.owner ? `${account.owner.name}, ${account.owner.email}` : null, account.city].filter(Boolean).join(' · ')"
        :back="{ href: route('platform.agencies.index'), label: 'Agencies' }"
    >
        <button type="button" class="btn btn-ghost" @click="((plan.plan_id = account.plan_id), (planning = true))">Change plan</button>
        <button v-if="!pays" type="button" class="btn btn-ghost" @click="extend">More trial days</button>
        <button v-if="works" type="button" class="btn btn-danger" @click="pausing = true">Pause</button>
        <button v-else type="button" class="btn btn-solid" @click="open">Open it again</button>
    </PageHead>

    <section class="card mb-3 flex flex-wrap items-center gap-x-8 gap-y-3">
        <div class="min-w-0 flex-1 basis-60">
            <p class="flex flex-wrap items-center gap-2">
                <b class="font-serif text-[24px] font-normal">{{ account.plan }}</b><Badge :tone="states[account.status][1]">{{
                    states[account.status][0]
                }}</Badge>
            </p>
            <p class="sub mt-1">
                <template v-if="account.status === 'trial'">The trial runs until {{ date(account.trial_ends_at) }}.</template
                ><template v-else-if="pays && account.subscription"
                    >{{ account.subscription.cancel_at_period_end ? 'Ends' : 'Next bill' }} on
                    {{ date(account.subscription.current_period_end) }}.</template
                ><template v-else>{{ account.suspended_reason }}</template>
            </p>
        </div>
        <p v-if="pays && account.subscription" class="text-right">
            <b class="text-[20px] font-semibold">{{ money(account.subscription.amount) }}</b><span class="hint block">{{
                account.subscription.cycle === 'yearly' ? 'a year' : 'a month'
            }}</span>
        </p>
    </section>
    <div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-5">
        <Stat
            label="Team"
            :value="number(account.users)"
            :text="account.seen_at ? `Seen ${ago(account.seen_at)}` : 'Never signed in'"
        /><Stat label="Leads" :value="number(account.leads)" text="Last 30 days" /><Stat
            label="Messages"
            :value="number(account.messages)"
            text="Last 30 days"
        /><Stat label="Trips" :value="number(account.trips)" text="In total" /><Stat
            label="AI cost"
            :value="money(account.ai_cost)"
            text="Last 30 days, paid by them"
            class="max-lg:col-span-2"
        />
    </div>

    <div class="grid items-start gap-3 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <section class="card card-flush">
            <h2 class="h3 p-5">Bills</h2>
            <div v-if="account.invoices.length" class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Number</th>
                            <th class="max-sm:hidden">Plan</th>
                            <th class="right">Amount</th>
                            <th>State</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="bill in account.invoices" :key="bill.id">
                            <td class="num whitespace-nowrap">
                                {{ bill.number }}<span class="hint block">{{ date(bill.due_on) }}</span>
                            </td>
                            <td class="max-sm:hidden">{{ bill.plan }}, {{ bill.cycle }}</td>
                            <td class="right num">{{ money(bill.amount) }}</td>
                            <td>
                                <Badge :tone="{ paid: 'green', due: 'amber' }[bill.status] ?? 'gray'">{{
                                    { paid: 'Paid', due: 'Open' }[bill.status] ?? 'Withdrawn'
                                }}</Badge>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Empty v-else small icon="receipt" title="No bills yet" text="They have not chosen a plan." />
        </section>
        <section class="card">
            <h2 class="h3">What they connected</h2>
            <ul v-if="account.connections.length" class="rows mt-2 text-[13px]">
                <li v-for="item in account.connections" :key="item.provider" class="flex items-center justify-between gap-3 py-2">
                    <span>{{ item.name }}</span><Badge :tone="looks[item.status][1]">{{ looks[item.status][0] }}</Badge>
                </li>
            </ul>
            <p v-else class="sub mt-2">Nothing yet.</p>
        </section>
    </div>

    <Modal
        v-model:open="planning"
        title="Change the plan"
        sub="Features change at once. The new price counts from the next bill."
        width="460px"
    >
        <form id="plan-form" class="flex flex-col gap-2" @submit.prevent="movePlan">
            <label
                v-for="item in plans"
                :key="item.id"
                class="flex cursor-pointer items-center gap-3 rounded-2xl border p-3.5"
                :class="plan.plan_id === item.id ? 'border-g500 bg-g50' : 'border-line'"
                ><input v-model="plan.plan_id" type="radio" :value="item.id" class="check" /><b class="flex-1 text-[13.5px]">{{
                    item.name
                }}</b
                ><span class="text-[13px]">{{ money(item.price_monthly, item.currency) }} a month</span></label
            >
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="planning = false">Cancel</button
            ><button form="plan-form" class="btn btn-solid" :disabled="plan.processing || plan.plan_id === account.plan_id">
                Change
            </button></template
        >
    </Modal>
    <Modal v-model:open="extending" title="More trial days" sub="Everything is open until the end of this day." width="400px">
        <form id="trial-form" @submit.prevent="saveTrial">
            <Field v-slot="{ id }" label="Until" :error="trial.errors.trial_until || trial.errors.form"
                ><input :id="id" v-model="trial.trial_until" type="date" class="input" :min="addDays(today(), 1)" required
            /></Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="extending = false">Cancel</button
            ><button form="trial-form" class="btn btn-solid" :disabled="trial.processing">Save</button></template
        >
    </Modal>
    <Modal
        v-model:open="pausing"
        :title="`Pause ${account.name}?`"
        sub="Their team can sign in and pay, nothing else. Automatic messages stop. No data is lost."
        width="460px"
    >
        <form id="pause-form" @submit.prevent="savePause">
            <Field v-slot="{ id }" label="Reason" hint="They read this when they sign in." :error="pause.errors.reason">
                <textarea :id="id" v-model="pause.reason" class="input" rows="3" maxlength="300" />
            </Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="pausing = false">Cancel</button
            ><button form="pause-form" class="btn btn-danger" :disabled="pause.processing || !pause.reason.trim()">
                Pause the agency
            </button></template
        >
    </Modal>
</template>
