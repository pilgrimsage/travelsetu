<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { money, symbol } from '@/lib/format';

/** The traveller said yes. Makes the trip, the two invoices and the payment link. */
const props = defineProps({ lead: { type: Object, required: true }, proposal: { type: Object, required: true } });
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({
    title: '',
    starts_on: '',
    nights: 1,
    adults: 1,
    children: 0,
    total: 0,
    advance: 0,
    balance_due_on: '',
    itinerary_version_id: null,
    send_link: true,
    collect_tcs: false,
    tcs_note: '',
    pan: '',
});
watch(
    open,
    (isOpen) =>
        isOpen &&
        (Object.assign(form, Object.fromEntries(Object.entries(props.proposal).filter(([key]) => key !== 'tcs')), {
            starts_on: props.proposal.starts_on ?? '',
            balance_due_on: props.proposal.balance_due_on ?? '',
            send_link: true,
            collect_tcs: props.proposal.tcs?.abroad ?? false,
            tcs_note: '',
            pan: '',
        }),
        form.clearErrors()),
);
const balance = computed(() => Math.max(0, Number(form.total || 0) - Number(form.advance || 0)));
// Null while TCS is switched off in Settings.
const tcs = computed(() => {
    const offer = props.proposal.tcs;
    if (!offer) return null;
    const percent = offer.has_pan || form.pan.length === 10 ? offer.percent : offer.percent_without_pan;

    const on = (price) => Math.round(Number(price || 0) * offer.counted * percent) / 100;

    return {
        ...offer,
        rate: percent,
        amount: on(form.total),
        all: Number(form.total || 0) + on(form.total),
        now: Number(form.advance || 0) + on(form.advance),
    };
});
const save = () =>
    form
        .transform(({ collect_tcs, tcs_note, pan, ...data }) => ({
            ...data,
            balance_due_on: data.balance_due_on || null,
            ...(tcs.value ? { collect_tcs, tcs_note, pan } : {}),
        }))
        .post(route('leads.confirm', props.lead.id), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <Modal
        v-model:open="open"
        title="Confirm the booking"
        :sub="`${lead.name} said yes. Check the numbers before the payment link goes out.`"
        width="560px"
    >
        <form id="confirm-form" class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field v-slot="{ id }" class="sm:col-span-2" label="Name of the trip" :error="form.errors.title"
                ><input :id="id" v-model="form.title" class="input" required
            /></Field>
            <Field v-slot="{ id }" label="Starts on" :error="form.errors.starts_on"
                ><input :id="id" v-model="form.starts_on" type="date" class="input" required
            /></Field>
            <Field v-slot="{ id }" label="Nights" :error="form.errors.nights"
                ><input :id="id" v-model="form.nights" type="number" min="1" max="90" class="input" required
            /></Field>
            <Field v-slot="{ id }" label="Adults" :error="form.errors.adults"
                ><input :id="id" v-model="form.adults" type="number" min="1" class="input" required
            /></Field>
            <Field v-slot="{ id }" label="Children" :error="form.errors.children"
                ><input :id="id" v-model="form.children" type="number" min="0" class="input"
            /></Field>
            <Field
                v-slot="{ id }"
                :label="`${form.collect_tcs ? 'Price without TCS' : 'They pay in total'} (${symbol()})`"
                hint="GST is included when your prices need it."
                :error="form.errors.total"
                ><input :id="id" v-model="form.total" type="number" min="1" step="any" class="input" required
            /></Field>
            <Field
                v-slot="{ id }"
                :label="`${form.collect_tcs ? 'Advance without TCS' : 'Advance now'} (${symbol()})`"
                :hint="balance ? `${money(balance)} stays as the balance.` : 'This pays the whole trip.'"
                :error="form.errors.advance"
                ><input :id="id" v-model="form.advance" type="number" min="1" step="any" class="input" required
            /></Field>
            <Field v-if="balance" v-slot="{ id }" label="Balance due on" :error="form.errors.balance_due_on"
                ><input :id="id" v-model="form.balance_due_on" type="date" class="input" :max="form.starts_on"
            /></Field>
            <label class="flex items-center gap-2.5 self-end pb-2.5 text-[13px]"
                ><input v-model="form.send_link" type="checkbox" class="check" />Send the payment link now</label
            >
            <section v-if="tcs" class="panel sm:col-span-2">
                <label class="flex items-start gap-2.5 text-[13px]"
                    ><input v-model="form.collect_tcs" type="checkbox" class="check mt-0.5" /><span
                        ><b class="font-semibold">Collect TCS</b
                        ><span class="hint block">{{
                            form.collect_tcs
                                ? `${tcs.rate}% on top, ${money(tcs.amount)}. They pay ${money(tcs.all)} in total, ${money(tcs.now)} of it now.`
                                : tcs.abroad
                                  ? 'This trip goes abroad, so TCS is usually due.'
                                  : 'This trip looks like it stays in India, so there is no TCS.'
                        }}</span></span
                    ></label
                >
                <Field
                    v-if="form.collect_tcs && !tcs.has_pan"
                    v-slot="{ id }"
                    class="mt-3"
                    label="PAN of the person who pays"
                    optional
                    :hint="`With a PAN it is ${tcs.percent}%. They can also type it on the payment page.`"
                    :error="form.errors.pan"
                    ><input
                        :id="id"
                        v-model.trim="form.pan"
                        class="input uppercase"
                        maxlength="10"
                        autocomplete="off"
                        placeholder="AAAAA0000A"
                /></Field>
                <Field
                    v-else-if="!form.collect_tcs && tcs.abroad"
                    v-slot="{ id }"
                    class="mt-3"
                    label="Why not?"
                    hint="Kept for your accountant. For example: the traveller does not live in India."
                    :error="form.errors.tcs_note"
                    ><input :id="id" v-model="form.tcs_note" class="input" maxlength="200" required
                /></Field>
            </section>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="confirm-form" class="btn btn-cta" :disabled="form.processing">Confirm the booking</button></template
        >
    </Modal>
</template>
