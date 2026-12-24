<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import PageHead from '@/components/ui/PageHead.vue';
import { date, money } from '@/lib/format';

const props = defineProps({ invoice: { type: Object, required: true } });
const form = useForm({});
const pay = () => form.post(route('billing.sandbox.confirm', props.invoice.id));
</script>

<template>
    <PageHead title="Practice payment" :back="{ href: route('billing.show'), label: 'Plan and billing' }" />
    <section class="card mx-auto max-w-[460px] text-center">
        <span class="tone-amber mx-auto flex size-12 items-center justify-center rounded-2xl"><Icon name="credit-card" :size="22" /></span>
        <h2 class="mt-3 font-serif text-[26px]">{{ money(invoice.amount, invoice.currency) }}</h2>
        <p class="sub">
            {{ invoice.plan }}, {{ invoice.cycle === 'yearly' ? 'one year' : 'one month' }} from {{ date(invoice.from)
            }}<template v-if="invoice.credit"
                >. {{ money(invoice.credit, invoice.currency) }} for the unused days of your plan before is taken off</template
            >
        </p>
        <p class="mt-4 rounded-xl bg-amber-bg px-4 py-3 text-[13px]">
            No real money moves. This page stands in for Razorpay until TravelSetu's own account is set up.
        </p>
        <button v-if="invoice.status === 'due'" type="button" class="btn btn-cta mt-5 w-full" :disabled="form.processing" @click="pay">
            Pretend to pay
        </button>
        <p v-else class="mt-5 text-[13px]">
            This bill is {{ invoice.status === 'paid' ? 'already paid' : 'no longer open' }}.
            <Link :href="route('billing.show')" class="link">Go back</Link>
        </p>
    </section>
</template>
