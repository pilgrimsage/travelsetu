<script setup>
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { today } from '@/lib/format';
import { languages, tripTypes } from '@/lib/words';

/** Change a customer, or add someone who travelled before you used TravelSetu. */
const props = defineProps({ customer: { type: Object, default: null } });
const open = defineModel('open', { type: Boolean, default: false });
const empty = {
    name: '',
    phone: '',
    email: '',
    language: '',
    company: '',
    gstin: '',
    pan: '',
    address: '',
    city: '',
    state: '',
    country: '',
    born_on: '',
    married_on: '',
    source: '',
    notes: '',
};
const form = useForm({
    ...empty,
    preferences: {},
    trip: { destination: '', starts_on: '', ends_on: '', total: '', adults: 2, group_type: 'Private' },
});
const wishes = { hotel: 'Hotel they like', meal: 'Meals', seat: 'Seat', vehicle: 'Vehicle', likes: 'Likes', avoid: 'Does not like' };

watch(open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    form.reset();
    if (props.customer)
        Object.assign(form, Object.fromEntries(Object.keys(empty).map((key) => [key, props.customer[key] ?? ''])), {
            preferences: { ...props.customer.preferences },
        });
});

function save() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (props.customer) form.transform(({ trip, ...data }) => data).patch(route('customers.update', props.customer.id), options);
    else form.transform((data) => data).post(route('customers.store'), options);
}
</script>

<template>
    <Modal
        v-model:open="open"
        side
        :title="customer ? 'Change the details' : 'Add a past customer'"
        :sub="customer ? customer.name : 'Someone who travelled with you before you used TravelSetu.'"
        width="600px"
    >
        <form id="customer-form" class="flex flex-col gap-4" @submit.prevent="save">
            <Field v-slot="{ id }" label="Name" :error="form.errors.name"
                ><input :id="id" v-model="form.name" class="input" maxlength="120" required
            /></Field>
            <div class="grid gap-3 sm:grid-cols-2">
                <Field v-slot="{ id }" label="Phone" :error="form.errors.phone"
                    ><input :id="id" v-model="form.phone" type="tel" class="input" placeholder="+91"
                /></Field>
                <Field v-slot="{ id }" label="Email" :error="form.errors.email"
                    ><input :id="id" v-model="form.email" type="email" class="input"
                /></Field>
                <Field v-slot="{ id }" label="Birthday" optional :error="form.errors.born_on"
                    ><input :id="id" v-model="form.born_on" type="date" class="input" :max="today()"
                /></Field>
                <Field v-slot="{ id }" label="Anniversary" optional :error="form.errors.married_on"
                    ><input :id="id" v-model="form.married_on" type="date" class="input" :max="today()"
                /></Field>
            </div>

            <template v-if="!customer">
                <h3 class="h3 border-t border-line pt-4">Their last trip</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <Field v-slot="{ id }" label="Where they went" :error="form.errors['trip.destination']"
                        ><input :id="id" v-model="form.trip.destination" class="input" maxlength="120" required
                    /></Field>
                    <Field v-slot="{ id }" label="Travelled as"
                        ><select :id="id" v-model="form.trip.group_type" class="input">
                            <option v-for="type in tripTypes" :key="type">{{ type }}</option>
                        </select></Field
                    >
                    <Field v-slot="{ id }" label="Left on" :error="form.errors['trip.starts_on']"
                        ><input :id="id" v-model="form.trip.starts_on" type="date" class="input" :max="today()" required
                    /></Field>
                    <Field v-slot="{ id }" label="Back on" :error="form.errors['trip.ends_on']"
                        ><input
                            :id="id"
                            v-model="form.trip.ends_on"
                            type="date"
                            class="input"
                            :min="form.trip.starts_on"
                            :max="today()"
                            required
                    /></Field>
                    <Field v-slot="{ id }" label="People" :error="form.errors['trip.adults']"
                        ><input :id="id" v-model="form.trip.adults" type="number" min="1" class="input" required
                    /></Field>
                    <Field
                        v-slot="{ id }"
                        label="What they paid"
                        optional
                        hint="Counts towards their lifetime value."
                        :error="form.errors['trip.total']"
                        ><input :id="id" v-model="form.trip.total" type="number" min="0" step="any" class="input"
                    /></Field>
                </div>
            </template>

            <template v-else>
                <h3 class="h3 border-t border-line pt-4">What they like</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <Field v-for="(label, key) in wishes" :key="key" v-slot="{ id }" :label="label"
                        ><input :id="id" v-model="form.preferences[key]" class="input" maxlength="200"
                    /></Field>
                </div>
                <h3 class="h3 border-t border-line pt-4">For invoices</h3>
                <div class="grid gap-3 sm:grid-cols-2">
                    <Field v-slot="{ id }" label="Company" optional
                        ><input :id="id" v-model="form.company" class="input" maxlength="160"
                    /></Field>
                    <Field v-slot="{ id }" label="GSTIN" optional :error="form.errors.gstin"
                        ><input :id="id" v-model="form.gstin" class="input uppercase" maxlength="15"
                    /></Field>
                    <Field v-slot="{ id }" label="PAN" optional hint="Lowers the TCS on trips abroad." :error="form.errors.pan"
                        ><input :id="id" v-model.trim="form.pan" class="input uppercase" maxlength="10" autocomplete="off"
                    /></Field>
                    <Field v-slot="{ id }" label="Address" optional
                        ><input :id="id" v-model="form.address" class="input" maxlength="250"
                    /></Field>
                    <Field v-slot="{ id }" label="City" optional><input :id="id" v-model="form.city" class="input" maxlength="80" /></Field>
                    <Field v-slot="{ id }" label="State" optional hint="Decides between CGST + SGST and IGST."
                        ><input :id="id" v-model="form.state" class="input" maxlength="80"
                    /></Field>
                </div>
            </template>

            <div class="grid gap-3 border-t border-line pt-4 sm:grid-cols-2">
                <Field v-slot="{ id }" label="Language" optional
                    ><input :id="id" v-model="form.language" class="input" list="customer-languages" maxlength="40" /><datalist
                        id="customer-languages"
                    >
                        <option v-for="language in languages" :key="language" :value="language" /></datalist
                ></Field>
                <Field v-slot="{ id }" label="How they found you" optional
                    ><input :id="id" v-model="form.source" class="input" maxlength="120"
                /></Field>
            </div>
            <Field v-slot="{ id }" label="What we know" optional hint="Shown in the list. Your team sees it, the customer does not.">
                <textarea :id="id" v-model="form.notes" class="input" rows="3" maxlength="2000" />
            </Field>
        </form>
        <template #foot>
            <button type="button" class="btn btn-ghost" @click="open = false">Cancel</button>
            <button form="customer-form" class="btn btn-cta" :disabled="form.processing">{{ customer ? 'Save' : 'Add them' }}</button>
        </template>
    </Modal>
</template>
