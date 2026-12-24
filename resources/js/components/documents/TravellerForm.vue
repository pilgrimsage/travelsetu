<script setup>
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { relations } from '@/lib/words';

const props = defineProps({ trip: { type: Object, required: true }, traveller: { type: Object, default: null } });
const open = defineModel('open', { type: Boolean, default: false });
const blank = { name: '', ticket_name: '', relation: '', born_on: '', gender: '', phone: '' };
const form = useForm({ ...blank });
watch(open, (isOpen) => isOpen && (form.clearErrors(), Object.keys(blank).forEach((key) => (form[key] = props.traveller?.[key] ?? ''))));
function save() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    props.traveller
        ? form.patch(route('documents.travellers.update', [props.trip.id, props.traveller.id]), options)
        : form.post(route('documents.travellers.store', props.trip.id), options);
}
</script>

<template>
    <Modal v-model:open="open" :title="traveller ? 'Edit traveller' : 'Add a traveller'" :sub="trip.title" width="500px">
        <form id="traveller-form" class="flex flex-col gap-4" @submit.prevent="save">
            <Field v-slot="{ id }" label="Name as on the passport or ID" :error="form.errors.name"
                ><input :id="id" v-model="form.name" class="input" maxlength="160" required
            /></Field>
            <Field
                v-slot="{ id }"
                label="Name on the ticket"
                optional
                hint="Fill it when the ticket is issued. If it differs from the ID, the pack is blocked."
                ><input :id="id" v-model="form.ticket_name" class="input" maxlength="160"
            /></Field>
            <div class="grid grid-cols-2 gap-3">
                <Field v-slot="{ id }" label="Who are they"
                    ><input :id="id" v-model="form.relation" class="input" :list="`${id}-list`" maxlength="60" /><datalist
                        :id="`${id}-list`"
                    >
                        <option v-for="r in relations" :key="r" :value="r" /></datalist
                ></Field>
                <Field v-slot="{ id }" label="Born on" optional :error="form.errors.born_on"
                    ><input :id="id" v-model="form.born_on" type="date" class="input"
                /></Field>
                <Field v-slot="{ id }" label="Gender" optional
                    ><select :id="id" v-model="form.gender" class="input">
                        <option value="">Not said</option>
                        <option value="female">Female</option>
                        <option value="male">Male</option>
                        <option value="other">Other</option>
                    </select></Field
                >
                <Field v-slot="{ id }" label="Phone" optional><input :id="id" v-model="form.phone" class="input" maxlength="30" /></Field>
            </div>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="traveller-form" class="btn btn-cta" :disabled="form.processing">
                {{ traveller ? 'Save' : 'Add' }}
            </button></template
        >
    </Modal>
</template>
