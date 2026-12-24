<script setup>
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import Modal from '@/components/ui/Modal.vue';

/** One lead, or many from the list. */
const props = defineProps({
    lead: { type: Object, default: null },
    ids: { type: Array, default: () => [] },
    reasons: { type: Array, required: true },
});
const emit = defineEmits(['done']);
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ reason: '', ids: [], action: 'lost' });
watch(open, (isOpen) => isOpen && form.reset());

function save() {
    const options = { preserveScroll: true, onSuccess: () => ((open.value = false), emit('done')) };
    props.lead
        ? form.post(route('leads.lost', props.lead.id), options)
        : form.transform((data) => ({ ...data, ids: props.ids })).post(route('leads.bulk'), options);
}
</script>

<template>
    <Modal
        v-model:open="open"
        :title="lead ? `Mark ${lead.name} lost` : `Mark ${ids.length} leads lost`"
        sub="Reminders stop. You can open the lead again at any time."
        width="460px"
    >
        <form id="lost-form" @submit.prevent="save">
            <fieldset>
                <legend class="label">Why?</legend>
                <div class="flex flex-wrap gap-2">
                    <label v-for="reason in reasons" :key="reason" class="chip cursor-pointer" :class="{ on: form.reason === reason }"
                        ><input v-model="form.reason" type="radio" name="reason" :value="reason" class="sr-only" />{{ reason }}</label
                    >
                </div>
            </fieldset>
            <p v-if="form.errors.reason" class="error">{{ form.errors.reason }}</p>
        </form>
        <template #foot>
            <button type="button" class="btn btn-ghost" @click="open = false">Cancel</button>
            <button form="lost-form" class="btn btn-danger" :disabled="form.processing || !form.reason">Mark lost</button>
        </template>
    </Modal>
</template>
