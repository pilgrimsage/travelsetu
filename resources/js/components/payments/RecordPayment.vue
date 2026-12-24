<script setup>
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { money, symbol, today } from '@/lib/format';
import { paymentMethods } from '@/lib/words';

/** Money that came in outside the payment link: cash, bank transfer, card machine. */
const props = defineProps({ invoice: { type: Object, default: null } });
const open = defineModel('open', { type: Boolean, default: false });
const emit = defineEmits(['done']);
const form = useForm({ amount: '', method: 'upi', reference: '', note: '', paid_on: '' });
watch(
    open,
    (isOpen) =>
        isOpen &&
        props.invoice &&
        Object.assign(form, {
            amount: props.invoice.remaining ?? props.invoice.amount,
            method: 'upi',
            reference: '',
            note: '',
            paid_on: today(),
        }),
);
const save = () =>
    form.post(route('payments.invoices.record', props.invoice.id), {
        preserveScroll: true,
        onSuccess: () => ((open.value = false), emit('done')),
    });
</script>

<template>
    <Modal
        v-model:open="open"
        title="Record a payment"
        :sub="
            invoice
                ? `${invoice.title}, ${invoice.number}. ${money(invoice.remaining ?? invoice.amount, invoice.currency)} is still to pay.`
                : ''
        "
        width="460px"
    >
        <form id="record-form" class="flex flex-col gap-4" @submit.prevent="save">
            <Field v-slot="{ id }" :label="`Amount received (${symbol(invoice?.currency)})`" :error="form.errors.amount"
                ><input :id="id" v-model="form.amount" type="number" min="1" step="any" class="input" required
            /></Field>
            <Field label="How they paid" :error="form.errors.method"
                ><div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="(label, key) in paymentMethods"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: form.method === key }"
                        @click="form.method = key"
                    >
                        {{ label }}
                    </button>
                </div></Field
            >
            <div class="grid grid-cols-2 gap-3">
                <Field v-slot="{ id }" label="Received on" :error="form.errors.paid_on"
                    ><input :id="id" v-model="form.paid_on" type="date" class="input" :max="today()" required
                /></Field>
                <Field v-slot="{ id }" label="Reference" optional hint="UTR, cheque or slip number" :error="form.errors.reference"
                    ><input :id="id" v-model="form.reference" class="input" maxlength="120"
                /></Field>
            </div>
            <Field v-slot="{ id }" label="Note" optional><input :id="id" v-model="form.note" class="input" maxlength="250" /></Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="record-form" class="btn btn-cta" :disabled="form.processing">
                Record {{ money(form.amount || 0, invoice?.currency) }}
            </button></template
        >
    </Modal>
</template>
