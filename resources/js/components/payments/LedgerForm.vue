<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { symbol, today } from '@/lib/format';

/** Something the system never saw: a refund, a fee, a goodwill discount. */
const props = defineProps({ trip: { type: Object, required: true }, tags: { type: Array, required: true } });
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ tag: 'discount', amount: '', note: '', entered_on: '' });
const tag = computed(() => props.tags.find((t) => t.key === form.tag));
const hints = {
    refund: 'You owe them this money. The trip moves to the Refunds list.',
    paid_back: 'The money has left your account. It settles a refund.',
    cancellation: 'Part of the price they no longer owe because the trip, or a piece of it, was cancelled.',
    discount: 'They owe less.',
    fee: 'They owe more, for example a date change fee.',
    extra: 'They owe more, for something added after the booking.',
};
watch(
    open,
    (isOpen) => isOpen && (form.clearErrors(), Object.assign(form, { tag: 'discount', amount: '', note: '', entered_on: today() })),
);
const save = () =>
    form.post(route('payments.ledger.store', props.trip.id), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <Modal v-model:open="open" title="Add a line to the ledger" :sub="trip.title" width="480px">
        <form id="ledger-form" class="flex flex-col gap-4" @submit.prevent="save">
            <Field label="What is it" :hint="hints[form.tag]" :error="form.errors.tag">
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="t in tags"
                        :key="t.key"
                        type="button"
                        class="chip"
                        :class="{ on: form.tag === t.key }"
                        @click="form.tag = t.key"
                    >
                        {{ t.label }}
                    </button>
                </div>
            </Field>
            <div class="grid grid-cols-2 gap-3">
                <Field v-slot="{ id }" :label="`Amount (${symbol(trip.currency)})`" :error="form.errors.amount"
                    ><input :id="id" v-model="form.amount" type="number" min="0.01" step="any" class="input" required
                /></Field>
                <Field v-slot="{ id }" label="Date" :error="form.errors.entered_on"
                    ><input :id="id" v-model="form.entered_on" type="date" class="input" :max="today()" required
                /></Field>
            </div>
            <Field v-slot="{ id }" label="What happened" :error="form.errors.note"
                ><input
                    :id="id"
                    v-model="form.note"
                    class="input"
                    maxlength="200"
                    placeholder="For example: airport pickup was late"
                    required
            /></Field>
            <p class="hint">
                Your name is kept with this line. {{ tag?.direction === 'debit' ? 'It raises the balance.' : 'It lowers the balance.' }}
            </p>
        </form>
        <template #foot>
            <button type="button" class="btn btn-ghost" @click="open = false">Cancel</button>
            <button form="ledger-form" class="btn btn-cta" :disabled="form.processing">Add the line</button>
        </template>
    </Modal>
</template>
