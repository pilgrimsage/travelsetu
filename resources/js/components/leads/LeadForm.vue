<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { ago } from '@/lib/format';
import { getJson } from '@/lib/http';
import { hotelCategories, languages, tripTypes } from '@/lib/words';

/** Adds a lead, or changes the details of one. */
const props = defineProps({
    lead: { type: Object, default: null },
    channels: { type: Array, default: () => [] },
    agents: { type: Array, default: () => [] },
    destinations: { type: Array, default: () => [] },
});
const open = defineModel('open', { type: Boolean, default: false });

const blank = {
    name: '',
    phone: '',
    email: '',
    channel: 'whatsapp',
    source: '',
    language: '',
    destination: '',
    travel_date: '',
    date_flexibility: '',
    nights: '',
    adults: '',
    children: '',
    trip_type: '',
    hotel_category: '',
    budget_per_person: '',
    pickup: '',
    drop_off: '',
    requests: '',
    assigned_to: '',
};
const form = useForm({ ...blank });
const same = ref(null);
let timer = null;

watch(open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    same.value = null;
    Object.keys(blank).forEach((key) => (form[key] = props.lead ? (props.lead[key] ?? '') : blank[key]));
});
watch(
    () => [form.phone, form.email],
    () => {
        clearTimeout(timer);
        if (props.lead || !open.value) return;
        timer = setTimeout(async () => {
            const known = form.phone.replace(/\D/g, '').length >= 8 || /@.+\./.test(form.email);
            same.value = known
                ? (await getJson(route('leads.check', { phone: form.phone, email: form.email })).catch(() => ({ lead: null }))).lead
                : null;
        }, 400);
    },
);

function save() {
    const clean = form.transform((data) =>
        Object.fromEntries(
            Object.entries(data)
                .filter(([key]) => !props.lead || !['channel', 'assigned_to'].includes(key))
                .map(([key, value]) => [key, value === '' ? null : value]),
        ),
    );
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    props.lead ? clean.patch(route('leads.update', props.lead.id), options) : clean.post(route('leads.store'), options);
}
</script>

<template>
    <Modal
        v-model:open="open"
        :title="lead ? 'Change the details' : 'Add a lead'"
        :sub="lead ? '' : 'Only the name and one way to reach them are needed. The rest can come later.'"
        width="720px"
    >
        <form id="lead-form" class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field v-slot="{ id, invalid }" label="Name" :error="form.errors.name"
                ><input :id="id" v-model="form.name" class="input" required :aria-invalid="invalid"
            /></Field>
            <Field v-if="!lead" v-slot="{ id }" label="They came from" :error="form.errors.channel">
                <select :id="id" v-model="form.channel" class="input">
                    <option v-for="c in channels" :key="c.value" :value="c.value">{{ c.label }}</option>
                </select>
            </Field>
            <Field v-else v-slot="{ id }" label="Source" optional :error="form.errors.source"
                ><input :id="id" v-model="form.source" class="input"
            /></Field>
            <Field v-slot="{ id, invalid }" label="Phone" :error="form.errors.phone"
                ><input :id="id" v-model="form.phone" type="tel" class="input" placeholder="+91 " :aria-invalid="invalid"
            /></Field>
            <Field v-slot="{ id, invalid }" label="Email" :error="form.errors.email"
                ><input :id="id" v-model="form.email" type="email" class="input" :aria-invalid="invalid"
            /></Field>

            <div
                v-if="same"
                class="flex items-center gap-3 rounded-xl bg-amber-bg px-4 py-3 text-[13px] text-amber sm:col-span-2"
                role="status"
            >
                <Icon name="users" /><span class="flex-1"
                    ><b>{{ same.name }}</b> is already here as {{ same.ref }} ({{ same.status
                    }}{{ same.destination ? `, ${same.destination}` : '' }}, {{ ago(same.created_at) }}).</span
                >
                <Link :href="same.url" class="btn btn-ghost btn-sm">Open</Link>
            </div>

            <Field v-slot="{ id }" label="Destination" optional :error="form.errors.destination">
                <input :id="id" v-model="form.destination" class="input" list="lead-destinations" />
                <datalist id="lead-destinations"><option v-for="d in destinations" :key="d" :value="d" /></datalist>
            </Field>
            <div class="grid grid-cols-2 gap-3">
                <Field v-slot="{ id }" label="Travel date" optional :error="form.errors.travel_date"
                    ><input :id="id" v-model="form.travel_date" type="date" class="input"
                /></Field>
                <Field v-slot="{ id }" label="Nights" optional :error="form.errors.nights"
                    ><input :id="id" v-model="form.nights" type="number" min="1" max="60" class="input"
                /></Field>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <Field v-slot="{ id }" label="Adults" optional :error="form.errors.adults"
                    ><input :id="id" v-model="form.adults" type="number" min="1" max="500" class="input"
                /></Field>
                <Field v-slot="{ id }" label="Children" optional :error="form.errors.children"
                    ><input :id="id" v-model="form.children" type="number" min="0" max="200" class="input"
                /></Field>
            </div>
            <Field v-slot="{ id }" label="Budget per person" optional :error="form.errors.budget_per_person"
                ><input :id="id" v-model="form.budget_per_person" type="number" min="0" step="any" class="input"
            /></Field>
            <Field v-slot="{ id }" label="Hotel category" optional :error="form.errors.hotel_category">
                <select :id="id" v-model="form.hotel_category" class="input">
                    <option value="">Not known yet</option>
                    <option v-for="h in hotelCategories" :key="h">{{ h }}</option>
                </select>
            </Field>
            <Field v-slot="{ id }" label="Kind of trip" optional :error="form.errors.trip_type">
                <select :id="id" v-model="form.trip_type" class="input">
                    <option value="">Not known yet</option>
                    <option v-for="t in tripTypes" :key="t">{{ t }}</option>
                </select>
            </Field>
            <Field v-slot="{ id }" label="Pickup" optional :error="form.errors.pickup"
                ><input :id="id" v-model="form.pickup" class="input"
            /></Field>
            <Field v-slot="{ id }" label="Drop" optional :error="form.errors.drop_off"
                ><input :id="id" v-model="form.drop_off" class="input"
            /></Field>
            <Field v-slot="{ id }" label="Language" optional :error="form.errors.language">
                <select :id="id" v-model="form.language" class="input">
                    <option value="">Not known yet</option>
                    <option v-for="l in languages" :key="l">{{ l }}</option>
                </select>
            </Field>
            <Field v-if="!lead" v-slot="{ id }" label="Give it to" optional :error="form.errors.assigned_to">
                <select :id="id" v-model="form.assigned_to" class="input">
                    <option value="">Use the routing rule</option>
                    <option v-for="a in agents" :key="a.id" :value="a.id">{{ a.name }}</option>
                </select>
            </Field>
            <Field v-else v-slot="{ id }" label="How fixed are the dates" optional :error="form.errors.date_flexibility"
                ><input :id="id" v-model="form.date_flexibility" class="input" placeholder="Fixed, or 3 days either way"
            /></Field>
            <Field v-slot="{ id }" class="sm:col-span-2" label="What they asked for" optional :error="form.errors.requests">
                <textarea :id="id" v-model="form.requests" class="input" rows="3" />
            </Field>
        </form>
        <template #foot>
            <button type="button" class="btn btn-ghost" @click="open = false">Cancel</button>
            <button form="lead-form" class="btn btn-cta" :disabled="form.processing">{{ lead ? 'Save' : 'Add lead' }}</button>
        </template>
    </Modal>
</template>
