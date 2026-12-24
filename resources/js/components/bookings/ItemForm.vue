<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { itemKinds, itemStatus } from '@/lib/words';

/** Add or change something a supplier delivers. The fields follow the kind. */
const props = defineProps({
    trip: { type: Object, required: true },
    item: { type: Object, default: null },
    catalogue: { type: Array, required: true },
});
const open = defineModel('open', { type: Boolean, default: false });
const blank = {
    kind: 'hotel',
    name: '',
    vendor: '',
    vendor_phone: '',
    vendor_email: '',
    reference: '',
    cost: '',
    sell: '',
    status: 'pending',
    note: '',
    details: {},
};
const form = useForm({ ...blank });
watch(open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    Object.assign(form, { ...blank, details: {} });
    if (props.item)
        Object.keys(blank).forEach((key) => (form[key] = key === 'details' ? { ...props.item.details } : (props.item[key] ?? '')));
    if (props.item && !props.item.cost) form.cost = '';
});
const fields = computed(() => props.catalogue.find((k) => k.key === form.kind).fields);
const save = () => {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    props.item
        ? form.patch(route('bookings.items.update', [props.trip.id, props.item.id]), options)
        : form.post(route('bookings.items.store', props.trip.id), options);
};
const names = {
    hotel: 'Hotel name',
    transport: 'Vehicle or transfer',
    guide: 'Guide name',
    train: 'Train name and number',
    flight: 'Airline and flight number',
    permit: 'Permit name',
    activity: 'Activity name',
    other: 'What is it',
};
</script>

<template>
    <Modal v-model:open="open" :title="item ? `Edit ${item.name}` : 'Add something to book'" width="640px">
        <form id="item-form" class="flex flex-col gap-4" @submit.prevent="save">
            <div v-if="!item" class="flex flex-wrap gap-1.5">
                <button
                    v-for="(kind, key) in itemKinds"
                    :key="key"
                    type="button"
                    class="chip"
                    :class="{ on: form.kind === key }"
                    @click="((form.kind = key), (form.details = {}))"
                >
                    <Icon :name="kind.icon" :size="14" />{{ kind.label }}
                </button>
            </div>
            <Field v-slot="{ id }" :label="names[form.kind]" :error="form.errors.name"
                ><input :id="id" v-model="form.name" class="input" maxlength="160" required
            /></Field>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <Field
                    v-for="(field, key) in fields"
                    :key="`${form.kind}-${key}`"
                    v-slot="{ id }"
                    :label="field.label"
                    :error="form.errors[`details.${key}`]"
                >
                    <template v-if="field.type === 'select'"
                        ><input :id="id" v-model="form.details[key]" class="input" :list="`${id}-list`" /><datalist :id="`${id}-list`">
                            <option v-for="o in field.options" :key="o" :value="o" /></datalist
                    ></template>
                    <input
                        v-else
                        :id="id"
                        v-model="form.details[key]"
                        class="input"
                        :type="field.type === 'datetime' ? 'datetime-local' : field.type"
                        :min="field.type === 'number' ? 0 : undefined"
                    />
                </Field>
            </div>
            <div class="panel grid gap-3 sm:grid-cols-2">
                <Field v-slot="{ id }" label="Supplier"><input :id="id" v-model="form.vendor" class="input" maxlength="160" /></Field>
                <Field v-slot="{ id }" label="Booking reference" :error="form.errors.reference"
                    ><input :id="id" v-model="form.reference" class="input" maxlength="80"
                /></Field>
                <Field v-slot="{ id }" label="Supplier email" :error="form.errors.vendor_email"
                    ><input :id="id" v-model="form.vendor_email" type="email" class="input"
                /></Field>
                <Field v-slot="{ id }" label="Supplier phone"
                    ><input :id="id" v-model="form.vendor_phone" class="input" maxlength="30"
                /></Field>
                <Field v-slot="{ id }" label="What it costs you" :error="form.errors.cost"
                    ><input :id="id" v-model="form.cost" type="number" min="0" step="any" class="input"
                /></Field>
                <Field v-slot="{ id }" label="What you charge" hint="Only needed when you keep profit item by item."
                    ><input :id="id" v-model="form.sell" type="number" min="0" step="any" class="input"
                /></Field>
            </div>
            <Field label="Status"
                ><div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="(state, key) in itemStatus"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: form.status === key }"
                        @click="form.status = key"
                    >
                        {{ state.label }}
                    </button>
                </div></Field
            >
            <Field v-slot="{ id }" label="Note for your team" optional>
                <textarea :id="id" v-model="form.note" class="input" rows="2" maxlength="1000" />
            </Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="item-form" class="btn btn-cta" :disabled="form.processing">{{ item ? 'Save' : 'Add' }}</button></template
        >
    </Modal>
</template>
