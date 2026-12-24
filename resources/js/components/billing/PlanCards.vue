<script setup>
import { computed, ref } from 'vue';
import { money, shortDate } from '@/lib/format';

/** The plans on sale, with the current one marked. "pick" sends the plan and how often to pay. */
const props = defineProps({
    plans: { type: Array, required: true },
    subscription: { type: Object, required: true },
    taxPercent: { type: Number, default: 0 },
    disabled: Boolean,
    busy: Boolean,
});
const emit = defineEmits(['pick']);
const cycle = ref(props.subscription.cycle ?? 'monthly');
const isTrial = computed(() => props.subscription.status === 'trial');
const price = (plan) => (cycle.value === 'yearly' ? plan.yearly / 12 : plan.monthly);
const saves = computed(() => Math.max(0, ...props.plans.map((plan) => Math.round((1 - plan.yearly / (plan.monthly * 12)) * 100))));
// The paid plan can be paid again only as a renewal, close to its last day.
const isMine = (plan) =>
    plan.current && !isTrial.value && props.subscription.status === 'active' && cycle.value === props.subscription.cycle;
const word = (plan) =>
    isMine(plan)
        ? 'Your plan'
        : plan.current && isTrial.value
          ? 'Keep this plan'
          : plan.current
            ? props.subscription.status === 'active'
                ? `Pay ${cycle.value === 'yearly' ? 'by the year' : 'by the month'}`
                : 'Pay and continue'
            : 'Choose this plan';
</script>

<template>
    <div>
        <div class="mb-4 flex flex-wrap items-center gap-3">
            <div class="seg" role="group" aria-label="How often you pay">
                <button type="button" :class="{ on: cycle === 'monthly' }" :aria-pressed="cycle === 'monthly'" @click="cycle = 'monthly'">
                    Monthly</button
                ><button type="button" :class="{ on: cycle === 'yearly' }" :aria-pressed="cycle === 'yearly'" @click="cycle = 'yearly'">
                    Yearly
                </button>
            </div>
            <span v-if="saves" class="badge tone-green">Save {{ saves }}% with yearly</span>
        </div>
        <div class="grid gap-3 md:grid-cols-3">
            <article v-for="plan in plans" :key="plan.id" class="card flex flex-col" :class="plan.current && 'ring-2 ring-g500'">
                <div class="flex items-start justify-between gap-2">
                    <h3 class="text-[17px] font-semibold">{{ plan.name }}</h3>
                    <span v-if="plan.current" class="badge tone-green">{{ isTrial ? 'You are trying this' : 'Your plan' }}</span>
                </div>
                <p class="hint mt-0.5 min-h-9">{{ plan.tagline }}</p>
                <p class="mt-3 flex items-baseline gap-1">
                    <span class="text-[28px] font-semibold tracking-tight">{{ money(Math.round(price(plan)), plan.currency) }}</span><span
                        class="hint"
                        >a month</span
                    >
                </p>
                <p class="hint">{{ cycle === 'yearly' ? `${money(plan.yearly, plan.currency)} once a year` : 'Paid each month' }}</p>
                <ul class="mt-4 flex flex-1 flex-col gap-2 text-[13px]">
                    <li v-for="line in plan.highlights" :key="line" class="flex gap-2">
                        <Icon name="check" :size="15" class="mt-0.5 shrink-0 text-brand" />{{ line }}
                    </li>
                </ul>
                <p v-if="plan.why_not && !plan.current" class="mt-4 rounded-xl bg-amber-bg px-3 py-2 text-[12px]">{{ plan.why_not }}</p>
                <button
                    type="button"
                    class="btn mt-5 w-full"
                    :class="plan.current ? 'btn-soft' : 'btn-solid'"
                    :disabled="disabled || busy || isMine(plan) || Boolean(plan.why_not && !plan.current)"
                    @click="emit('pick', plan, cycle)"
                >
                    {{ word(plan) }}
                </button>
            </article>
        </div>
        <p class="hint mt-3">
            <template v-if="taxPercent">{{ taxPercent }}% GST is added to these prices.</template
            ><template v-if="isTrial && subscription.ends_at">
                Everything is open until your trial ends on {{ shortDate(subscription.ends_at) }}, whichever plan you choose. If you pay
                before that day, your first paid {{ cycle === 'yearly' ? 'year' : 'month' }} starts after it.</template
            ><template v-if="subscription.unused">
                The days left on your plan are worth {{ money(subscription.unused, plans.find((plan) => plan.current)?.currency) }}. They
                come off the first bill when you change plans.</template
            >
        </p>
    </div>
</template>
