<script setup>
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';

/** `call` is a planned call that is now being written down. */
const props = defineProps({ lead: { type: Object, required: true }, call: { type: Object, default: null } });
const open = defineModel('open', { type: Boolean, default: false });
const outcomes = {
    connected: 'We talked',
    no_answer: 'No answer',
    callback: 'Call back later',
    not_interested: 'Not interested',
    wrong_number: 'Wrong number',
};
const form = useForm({
    outcome: 'connected',
    interest: 'warm',
    minutes: 5,
    brief: '',
    objection: '',
    promise: '',
    next_step: '',
    next_step_at: '',
});
watch(open, (isOpen) => isOpen && (form.reset(), form.clearErrors()));
const save = () =>
    form
        .transform((data) => ({
            ...Object.fromEntries(Object.entries(data).map(([k, v]) => [k, v === '' ? null : v])),
            lead_id: props.lead.id,
            call_id: props.call?.id ?? null,
            interest: data.outcome === 'connected' ? data.interest : null,
            minutes: data.outcome === 'connected' ? data.minutes : 0,
        }))
        .post(route('calls.log'), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <Modal v-model:open="open" title="Write down a call" :sub="`With ${lead.name}`" width="500px">
        <form id="log-form" class="flex flex-col gap-4" @submit.prevent="save">
            <fieldset>
                <legend class="label">How did it go?</legend>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="(label, key) in outcomes"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: form.outcome === key }"
                        @click="form.outcome = key"
                    >
                        {{ label }}
                    </button>
                </div>
            </fieldset>
            <template v-if="form.outcome === 'connected'">
                <div class="grid grid-cols-2 gap-3">
                    <Field v-slot="{ id }" label="How interested?"
                        ><select :id="id" v-model="form.interest" class="input">
                            <option value="hot">Hot</option>
                            <option value="warm">Warm</option>
                            <option value="cold">Cold</option>
                        </select></Field
                    >
                    <Field v-slot="{ id }" label="Minutes"
                        ><input :id="id" v-model="form.minutes" type="number" min="0" max="300" class="input"
                    /></Field>
                </div>
                <Field v-slot="{ id }" label="What was said" :error="form.errors.brief">
                    <textarea :id="id" v-model="form.brief" class="input" rows="3" />
                </Field>
                <Field v-slot="{ id }" label="What holds them back" optional
                    ><input :id="id" v-model="form.objection" class="input"
                /></Field>
                <Field v-slot="{ id }" label="What did we promise" optional><input :id="id" v-model="form.promise" class="input" /></Field>
            </template>
            <div class="grid gap-3 sm:grid-cols-2">
                <Field v-slot="{ id }" label="Next step" optional><input :id="id" v-model="form.next_step" class="input" /></Field>
                <Field v-slot="{ id }" label="By when" optional :error="form.errors.next_step_at"
                    ><input :id="id" v-model="form.next_step_at" type="datetime-local" class="input"
                /></Field>
            </div>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="log-form" class="btn btn-cta" :disabled="form.processing">Save the call</button></template
        >
    </Modal>
</template>
