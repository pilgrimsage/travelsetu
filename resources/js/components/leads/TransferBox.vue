<script setup>
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import Avatar from '@/components/ui/Avatar.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { plural } from '@/lib/format';

const props = defineProps({
    lead: { type: Object, default: null },
    ids: { type: Array, default: () => [] },
    team: { type: Array, required: true },
});
const emit = defineEmits(['done']);
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ user_id: null, reason: '', ids: [], action: 'assign' });
watch(open, (isOpen) => isOpen && form.reset());
const quick = ['They speak the language', 'They know this destination', 'I am on leave', 'My list is full', 'The traveller asked for them'];

function save() {
    const options = { preserveScroll: true, onSuccess: () => ((open.value = false), emit('done')) };
    props.lead
        ? form.post(route('leads.transfer', props.lead.id), options)
        : form.transform((data) => ({ ...data, ids: props.ids, reason: data.reason || null })).post(route('leads.bulk'), options);
}
</script>

<template>
    <Modal
        v-model:open="open"
        :title="lead ? `Hand over ${lead.name}` : `Give ${ids.length} leads to someone`"
        sub="The next person gets a short summary, what was promised and the next step."
        width="480px"
    >
        <form id="transfer-form" class="flex flex-col gap-4" @submit.prevent="save">
            <fieldset>
                <legend class="label">Who takes over?</legend>
                <div class="flex flex-col gap-1.5">
                    <label
                        v-for="person in team"
                        :key="person.id"
                        class="flex items-center gap-3 rounded-xl border px-3 py-2"
                        :class="[
                            form.user_id === person.id ? 'border-g500 bg-g50' : 'border-line',
                            person.is_owner_of_lead ? 'opacity-55' : 'cursor-pointer',
                        ]"
                    >
                        <input
                            v-model="form.user_id"
                            type="radio"
                            name="person"
                            :value="person.id"
                            class="sr-only"
                            :disabled="person.is_owner_of_lead"
                        />
                        <Avatar :name="person.name" :photo="person.photo" :size="32" />
                        <span class="min-w-0 flex-1"
                            ><span class="block text-[13px] font-semibold">{{ person.name }}</span
                            ><span class="hint clamp-1 block">{{ [person.role, person.speciality].filter(Boolean).join(', ') }}</span></span
                        >
                        <span class="hint">{{
                            person.is_owner_of_lead ? 'Has it now' : person.open !== undefined ? plural(person.open, 'open lead') : ''
                        }}</span>
                    </label>
                </div>
                <p v-if="form.errors.user_id" class="error">{{ form.errors.user_id }}</p>
            </fieldset>
            <Field v-slot="{ id }" label="Why?" :optional="!lead" :error="form.errors.reason">
                <div class="mb-2 flex flex-wrap gap-1.5">
                    <button
                        v-for="q in quick"
                        :key="q"
                        type="button"
                        class="chip"
                        :class="{ on: form.reason === q }"
                        @click="form.reason = q"
                    >
                        {{ q }}
                    </button>
                </div>
                <textarea :id="id" v-model="form.reason" class="input" rows="2" />
            </Field>
        </form>
        <template #foot>
            <button type="button" class="btn btn-ghost" @click="open = false">Cancel</button>
            <button form="transfer-form" class="btn btn-cta" :disabled="form.processing || !form.user_id">Hand over</button>
        </template>
    </Modal>
</template>
