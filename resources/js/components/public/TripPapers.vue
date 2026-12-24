<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import Field from '@/components/ui/Field.vue';
import FileButton from '@/components/ui/FileButton.vue';
import Modal from '@/components/ui/Modal.vue';
import { fileSize, today } from '@/lib/format';
import { paperIcons } from '@/lib/words';

/** The papers of every traveller, with a simple way to send a photo of each. */
const props = defineProps({ token: { type: String, required: true }, travellers: { type: Array, required: true }, locked: Boolean });

const states = {
    missing: { label: 'We need this', tone: 'amber' },
    rejected: { label: 'Please send again', tone: 'red' },
    received: { label: 'We are checking it', tone: 'purple' },
    in_process: { label: 'We are arranging it', tone: 'blue' },
    verified: { label: 'All good', tone: 'green' },
};
const stateOf = (document) =>
    document.status === 'missing' && !document.required ? { label: 'If you have it', tone: 'gray' } : states[document.status];

const open = ref(false);
const current = ref(null);
const form = useForm({ traveller: null, type: '', file: null, number: '', name_on_document: '', expires_on: '' });
const isPhoto = computed(() => current.value?.type === 'photo');
function start(traveller, document) {
    form.clearErrors();
    form.reset();
    Object.assign(form, { traveller: traveller.id, type: document.type, name_on_document: traveller.name });
    current.value = { ...document, person: traveller.name };
    open.value = true;
}
const send = () => form.post(route('public.trip.upload', props.token), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <div class="flex flex-col gap-4">
        <section v-for="traveller in travellers" :key="traveller.id" class="card card-flush">
            <header class="border-b border-line px-5 py-3.5">
                <h3 class="text-[16px] font-semibold">{{ traveller.name }}</h3>
                <p v-if="traveller.relation" class="hint">{{ traveller.relation }}</p>
            </header>
            <ul class="rows px-5">
                <li v-for="document in traveller.documents" :key="document.type" class="flex items-center gap-3 py-3">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-g50 text-brand"
                        ><Icon :name="paperIcons[document.type] ?? 'file'" :size="19"
                    /></span>
                    <div class="min-w-0 flex-1">
                        <b class="block font-semibold">{{ document.label }}</b><Badge :tone="stateOf(document).tone">{{
                            stateOf(document).label
                        }}</Badge>
                        <p v-if="document.note" class="mt-1 text-[13px] text-red">{{ document.note }}</p>
                    </div>
                    <button
                        v-if="!['verified', 'in_process'].includes(document.status)"
                        type="button"
                        class="btn"
                        :class="document.required && document.status !== 'received' ? 'btn-solid' : 'btn-ghost'"
                        :disabled="locked"
                        @click="start(traveller, document)"
                    >
                        {{ document.file_name ? 'Replace' : 'Send'
                        }}<span class="sr-only"> {{ document.label }} of {{ traveller.name }}</span>
                    </button>
                </li>
            </ul>
        </section>
        <p class="hint flex items-start gap-2 px-1">
            <Icon name="lock" :size="15" class="mt-px shrink-0" />Your papers are kept private. Only the people who plan your trip can see
            them.
        </p>

        <Modal
            v-model:open="open"
            :title="current ? `${current.label} of ${current.person}` : ''"
            :sub="isPhoto ? 'A plain background and a clear face.' : 'All four corners in the picture and every letter easy to read.'"
        >
            <form id="paper" class="flex flex-col gap-4 text-[14px]" @submit.prevent="send">
                <Field :error="form.errors.file">
                    <FileButton
                        accept="image/jpeg,image/png,image/webp,application/pdf"
                        class="btn btn-soft btn-lg w-full"
                        :max-mb="15"
                        @pick="(file) => ((form.file = file), form.clearErrors('file'))"
                        ><Icon name="upload" :size="18" />{{
                            form.file ? 'Choose another file' : 'Take a photo or choose a file'
                        }}</FileButton
                    >
                    <p v-if="form.file" class="mt-2 flex items-center gap-2 text-[13px]">
                        <Icon name="circle-check" :size="16" class="shrink-0 text-g500" /><span class="min-w-0 truncate">{{
                            form.file.name
                        }}</span
                        ><span class="hint shrink-0">{{ fileSize(form.file.size) }}</span>
                    </p>
                </Field>
                <template v-if="!isPhoto">
                    <Field v-slot="{ id, invalid }" label="Name as it is written on it" :error="form.errors.name_on_document"
                        ><input :id="id" v-model="form.name_on_document" class="input" maxlength="120" :aria-invalid="invalid"
                    /></Field>
                    <Field v-slot="{ id, invalid }" :label="`${current?.label} number`" optional :error="form.errors.number"
                        ><input :id="id" v-model="form.number" class="input" maxlength="40" autocomplete="off" :aria-invalid="invalid"
                    /></Field>
                    <Field v-if="current?.expires" v-slot="{ id, invalid }" label="Valid until" :error="form.errors.expires_on"
                        ><input :id="id" v-model="form.expires_on" type="date" class="input" :min="today()" :aria-invalid="invalid"
                    /></Field>
                    <p v-if="current?.type === 'aadhaar'" class="hint">
                        You can send a masked Aadhaar that shows only the last four digits.
                    </p>
                </template>
            </form>
            <template #foot
                ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
                ><button type="submit" form="paper" class="btn btn-cta" :disabled="form.processing || !form.file">
                    {{ form.processing ? `Sending${form.progress ? ` ${form.progress.percentage}%` : '…'}` : 'Send' }}
                </button></template
            >
        </Modal>
    </div>
</template>
