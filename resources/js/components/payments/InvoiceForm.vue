<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { addDays, money, symbol, today } from '@/lib/format';
import { invoiceKinds } from '@/lib/payments';

/** Make an invoice, or change one that is still open. */
const props = defineProps({
    trip: { type: Object, required: true },
    invoice: { type: Object, default: null },
    /** What the traveller owes that is on no invoice yet. */
    left: { type: Number, default: 0 },
    tcs: { type: Object, required: true },
});
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ kind: 'balance', title: '', price: '', due_on: '', note: '' });
const received = computed(() => (props.invoice ? props.invoice.amount - props.invoice.remaining : 0));
// An open invoice keeps its rate, a new one gets the rate of today.
const rate = computed(() => (props.invoice ? props.invoice.tcs_percent : props.tcs.collects ? props.tcs.percent : 0));
const extra = computed(() => Math.round(Number(form.price || 0) * props.tcs.counted * rate.value) / 100);
const hint = computed(() =>
    [
        rate.value && form.price
            ? `With ${money(extra.value, props.trip.currency)} TCS they pay ${money(Number(form.price) + extra.value, props.trip.currency)}.`
            : '',
        received.value > 0 ? `${money(received.value, props.trip.currency)} is already paid.` : '',
    ]
        .filter(Boolean)
        .join(' '),
);

watch(open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    const { kind, title, price, due_on, note } = props.invoice ?? {};
    Object.assign(
        form,
        props.invoice
            ? { kind, title, price, due_on: due_on ?? '', note: note ?? '' }
            : {
                  kind: props.left > 0 ? 'balance' : 'extra',
                  title: '',
                  price: props.left > 0 ? props.left : '',
                  due_on: addDays(today(), 3),
                  note: '',
              },
    );
});

function save() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (props.invoice) form.patch(route('payments.invoices.update', props.invoice.id), options);
    else form.post(route('payments.invoices.store', props.trip.id), options);
}
</script>

<template>
    <Modal
        v-model:open="open"
        :title="invoice ? `Change ${invoice.number}` : 'New invoice'"
        :sub="left > 0 && !invoice ? `${money(left, trip.currency)} is on no invoice yet.` : trip.title"
        width="480px"
    >
        <form id="invoice-form" class="flex flex-col gap-4" @submit.prevent="save">
            <Field v-if="!invoice" label="What is it for" :error="form.errors.kind">
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="(label, key) in invoiceKinds"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: form.kind === key }"
                        @click="form.kind = key"
                    >
                        {{ label }}
                    </button>
                </div>
            </Field>
            <Field
                v-slot="{ id }"
                label="Name on the invoice"
                :optional="!invoice"
                :hint="invoice ? '' : 'Leave it empty for a standard name.'"
                :error="form.errors.title"
            >
                <input :id="id" v-model="form.title" class="input" maxlength="120" />
            </Field>
            <div class="grid grid-cols-2 gap-3">
                <Field
                    v-slot="{ id }"
                    :label="`${rate ? 'Price without TCS' : 'Amount'} (${symbol(trip.currency)})`"
                    :hint="hint"
                    :error="form.errors.price"
                >
                    <input :id="id" v-model="form.price" type="number" min="1" step="any" class="input" required />
                </Field>
                <Field v-slot="{ id }" label="Due on" :error="form.errors.due_on"
                    ><input :id="id" v-model="form.due_on" type="date" class="input" required
                /></Field>
            </div>
            <Field v-if="invoice" v-slot="{ id }" label="Note for your team" optional
                ><input :id="id" v-model="form.note" class="input" maxlength="500"
            /></Field>
        </form>
        <template #foot>
            <button type="button" class="btn btn-ghost" @click="open = false">Cancel</button>
            <button form="invoice-form" class="btn btn-cta" :disabled="form.processing">{{ invoice ? 'Save' : 'Make the invoice' }}</button>
        </template>
    </Modal>
</template>
