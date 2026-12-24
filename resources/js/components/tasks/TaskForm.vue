<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { clock, today } from '@/lib/format';

const props = defineProps({
    leadId: { type: Number, default: null },
    tripId: { type: Number, default: null },
    team: { type: Array, default: () => [] },
    kind: { type: String, default: 'task' },
    day: { type: String, default: null },
    busy: { type: Array, default: null },
    title: { type: String, default: '' },
});
const open = defineModel('open', { type: Boolean, default: false });
const me = usePage().props.auth.id;
const form = useForm({ title: '', note: '', day: '', time: '', assigned_to: me });
watch(
    open,
    (isOpen) =>
        isOpen &&
        Object.assign(form, {
            title: props.title,
            note: '',
            day: props.day ?? today(),
            time: props.kind === 'reminder' ? '11:00' : '',
            assigned_to: me,
        }) &&
        form.clearErrors(),
);
const isBusy = computed(() => props.busy && form.time >= props.busy[0] && form.time < props.busy[1]);

function save() {
    form.transform((data) => ({
        title: data.title,
        note: data.note || null,
        kind: props.kind,
        lead_id: props.leadId,
        trip_id: props.tripId,
        assigned_to: data.assigned_to,
        due_at: data.day ? `${data.day}T${data.time || '18:00'}` : null,
    })).post(route('tasks.store'), { preserveScroll: true, onSuccess: () => (open.value = false) });
}
</script>

<template>
    <Modal v-model:open="open" :title="kind === 'reminder' ? 'Set a reminder' : 'Add a task'" width="460px">
        <form id="task-form" class="flex flex-col gap-4" @submit.prevent="save">
            <Field v-slot="{ id }" label="What has to be done?" :error="form.errors.title"
                ><input :id="id" v-model="form.title" class="input" required
            /></Field>
            <div class="grid grid-cols-2 gap-3">
                <Field v-slot="{ id }" label="Day" :error="form.errors.due_at"
                    ><input :id="id" v-model="form.day" type="date" class="input"
                /></Field>
                <Field v-slot="{ id }" label="Time"><input :id="id" v-model="form.time" type="time" class="input" /></Field>
            </div>
            <p v-if="isBusy" class="-mt-2 rounded-xl bg-amber-bg px-3 py-2 text-[12.5px] text-amber">
                <Icon name="clock" :size="14" class="mr-1 inline" />The traveller asked not to be called between {{ clock(busy[0]) }} and
                {{ clock(busy[1]) }}.
            </p>
            <Field v-if="team.length" v-slot="{ id }" label="Who does it?"
                ><select :id="id" v-model="form.assigned_to" class="input">
                    <option v-for="p in team" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select></Field
            >
            <Field v-slot="{ id }" label="Note" optional><textarea :id="id" v-model="form.note" class="input" rows="2" /></Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="task-form" class="btn btn-cta" :disabled="form.processing">Save</button></template
        >
    </Modal>
</template>
