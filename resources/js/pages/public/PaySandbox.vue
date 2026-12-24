<script setup>
import { useForm } from '@inertiajs/vue3';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { money } from '@/lib/format';

const props = defineProps({ link: { type: Object, required: true }, invoice: { type: Object, required: true } });
const methods = { upi: ['UPI', 'qrcode'], card: ['Card', 'credit-card'], netbanking: ['Net banking', 'building-bank'] };
const form = useForm({ method: 'upi', works: true });
function finish(works) {
    form.works = works;
    form.post(route('public.pay.sandbox.confirm', [props.invoice.token, props.link.id]));
}
</script>

<template>
    <PublicLayout width="440px">
        <section class="card text-center sm:!p-8">
            <span class="badge tone-amber">Practice payment</span>
            <h1 class="num mt-3 text-[34px] font-semibold">{{ money(link.amount, invoice.currency) }}</h1>
            <p class="text-ink3">{{ invoice.title }}, {{ invoice.number }}</p>
            <template v-if="link.status === 'created'">
                <fieldset class="mt-6">
                    <legend class="sr-only">How would you pay?</legend>
                    <div class="grid grid-cols-3 gap-2">
                        <label
                            v-for="(method, key) in methods"
                            :key="key"
                            class="flex flex-col items-center gap-1.5 rounded-2xl border px-2 py-3.5 text-[13px] font-medium has-focus-visible:outline-2 has-focus-visible:outline-g500"
                            :class="form.method === key ? 'border-g500 bg-g50 text-brand' : 'border-line text-ink2'"
                            ><input v-model="form.method" type="radio" name="method" :value="key" class="sr-only" /><Icon
                                :name="method[1]"
                                :size="21"
                            />{{ method[0] }}</label
                        >
                    </div>
                </fieldset>
                <button type="button" class="btn btn-cta btn-lg mt-5 w-full" :disabled="form.processing" @click="finish(true)">
                    Pretend to pay
                </button>
                <button type="button" class="btn btn-plain mt-2" :disabled="form.processing" @click="finish(false)">
                    Let the payment fail
                </button>
            </template>
            <p v-else class="mt-5 text-ink2">
                This payment link is {{ link.status === 'paid' ? 'already paid' : 'closed' }}.
                <a :href="route('public.pay', invoice.token)" class="link">Go back to the invoice</a>
            </p>
            <p class="hint mt-5">No real money moves. This page stands in for the payment company until the agency connects one.</p>
        </section>
    </PublicLayout>
</template>
