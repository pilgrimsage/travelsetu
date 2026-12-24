<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import FileButton from '@/components/ui/FileButton.vue';
import Modal from '@/components/ui/Modal.vue';

/** Collect a paper for one traveller, change the details of one we have, or file one that came in a chat. */
const props = defineProps({
    trip: { type: Object, required: true },
    traveller: { type: Object, default: null },
    paper: { type: Object, default: null },
    type: { type: String, default: null },
    types: { type: Array, required: true },
    // From a chat: who it can belong to, and { message_id, index, name } of the file.
    travellers: { type: Array, default: () => [] },
    sent: { type: Object, default: null },
});
const open = defineModel('open', { type: Boolean, default: false });
const who = ref(null);
const person = computed(() => props.traveller ?? props.travellers.find((t) => t.id === who.value));
const form = useForm({ type: 'passport', number: '', name_on_document: '', expires_on: '', status: 'received', note: '', file: null });
watch(open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    who.value = props.travellers[0]?.id ?? null;
    const free = props.types.find((t) => !person.value?.papers.some((p) => p.type === t.key))?.key;
    Object.assign(form, {
        type: props.paper?.type ?? props.type ?? free ?? 'other',
        number: '',
        name_on_document: props.paper?.name ?? '',
        expires_on: props.paper?.expires_on ?? '',
        status: ['missing', 'in_process'].includes(props.paper?.status) ? props.paper.status : 'received',
        note: props.paper?.note ?? '',
        file: null,
    });
});
const expires = computed(() => ['passport', 'visa', 'insurance'].includes(form.type));
// A checked paper stays checked unless a new file comes in.
const save = () =>
    form
        .transform((data) => ({
            ...data,
            status: props.paper?.status === 'verified' && !data.file ? null : data.status,
            message_id: props.sent?.message_id,
            index: props.sent?.index,
        }))
        .post(route('documents.papers.save', [props.trip.id, person.value.id]), {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
        });
</script>

<template>
    <Modal
        v-model:open="open"
        :title="paper ? paper.label : sent ? 'Keep as a travel paper' : 'Collect a paper'"
        :sub="sent ? trip.title : traveller?.name"
        width="500px"
    >
        <form id="paper-form" class="flex flex-col gap-4" @submit.prevent="save">
            <Field v-if="sent" v-slot="{ id }" label="Whose is it"
                ><select :id="id" v-model="who" class="input">
                    <option v-for="t in travellers" :key="t.id" :value="t.id">{{ t.name }}</option>
                </select></Field
            >
            <Field v-if="!paper" v-slot="{ id }" label="Which paper" :error="form.errors.type"
                ><select :id="id" v-model="form.type" class="input">
                    <option v-for="t in types" :key="t.key" :value="t.key">{{ t.label }}</option>
                </select></Field
            >
            <div class="grid grid-cols-2 gap-3">
                <Field
                    v-slot="{ id }"
                    label="Number"
                    :hint="paper?.number ? `We have one ending in ${paper.number.slice(-4)}. Leave empty to keep it.` : ''"
                    :error="form.errors.number"
                    ><input :id="id" v-model="form.number" class="input" maxlength="60" autocomplete="off"
                /></Field>
                <Field v-if="expires" v-slot="{ id }" label="Valid until" :error="form.errors.expires_on"
                    ><input :id="id" v-model="form.expires_on" type="date" class="input"
                /></Field>
            </div>
            <Field v-slot="{ id }" label="Name as printed on it" hint="We compare it with the name on the ticket."
                ><input :id="id" v-model="form.name_on_document" class="input" maxlength="160" :placeholder="person?.name"
            /></Field>
            <Field v-if="!sent" label="Status"
                ><div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="(label, key) in { received: 'We have it', in_process: 'In process', missing: 'Not received' }"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: form.status === key }"
                        @click="form.status = key"
                    >
                        {{ label }}
                    </button>
                </div></Field
            >
            <Field v-if="!sent" label="File" :error="form.errors.file"
                ><FileButton :max-mb="15" class="btn btn-ghost w-full" @pick="(file) => ((form.file = file), (form.status = 'received'))"
                    ><Icon name="upload" :size="15" />{{
                        form.file ? form.file.name : paper?.file ? 'Replace the file' : 'Upload a photo or a PDF'
                    }}</FileButton
                ></Field
            >
            <Field v-slot="{ id }" label="Note" optional><input :id="id" v-model="form.note" class="input" maxlength="500" /></Field>
        </form>
        <template #foot
            ><span class="hint mr-auto flex items-center gap-1.5"><Icon name="lock" :size="13" />Numbers are stored encrypted.</span
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="paper-form" class="btn btn-cta" :disabled="form.processing">Save</button></template
        >
    </Modal>
</template>
