<script setup>
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { today } from '@/lib/format';
import { kinds } from '@/lib/calendar';

const props = defineProps({
    item: { type: Object, default: null },
    day: { type: String, default: null },
    types: { type: Object, required: true },
    team: { type: Array, default: () => [] },
    trips: { type: Array, default: () => [] },
});
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ type: 'trip', title: '', day: '', until: '', time: '', trip_id: null, user_id: null, note: '', also_task: false });
const to24 = (time) => {
    const [, h, m, half] = /^(\d+):(\d+) (AM|PM)$/.exec(time ?? '') ?? [];

    return h ? `${String((Number(h) % 12) + (half === 'PM' ? 12 : 0)).padStart(2, '0')}:${m}` : '';
};
watch(open, (isOpen) => {
    if (!isOpen) return;
    form.reset();
    form.clearErrors();
    const e = props.item;
    Object.assign(
        form,
        e
            ? {
                  type: e.type,
                  title: e.title,
                  day: e.date,
                  until: e.until !== e.date ? e.until : '',
                  time: to24(e.time),
                  trip_id: e.trip_id ?? null,
                  note: e.text === 'Added by hand' ? '' : (e.text ?? ''),
              }
            : { type: 'employees', day: props.day ?? today() },
    );
});
function save() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    form.transform((data) => ({ ...data, until: data.until || null, time: data.time || null, note: data.note || null }));
    props.item ? form.patch(route('calendar.update', props.item.event_id), options) : form.post(route('calendar.store'), options);
}
</script>

<template>
    <Modal
        v-model:open="open"
        :title="item ? 'Change this entry' : 'Add to the calendar'"
        sub="Trips, payments and follow-ups add themselves. This is for everything else."
        width="500px"
    >
        <form id="event-form" class="flex flex-col gap-4" @submit.prevent="save">
            <Field label="What kind" :error="form.errors.type"
                ><div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="(label, key) in types"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: form.type === key }"
                        @click="form.type = key"
                    >
                        <Icon :name="kinds[key].icon" :size="14" />{{ label }}
                    </button>
                </div></Field
            >
            <Field v-slot="{ id }" label="Title" :error="form.errors.title"
                ><input
                    :id="id"
                    v-model="form.title"
                    class="input"
                    required
                    maxlength="200"
                    placeholder="Team meeting, hotel visit, visa office closed"
            /></Field>
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                <Field v-slot="{ id }" label="Day" :error="form.errors.day"
                    ><input :id="id" v-model="form.day" type="date" class="input" required
                /></Field>
                <Field v-slot="{ id }" label="Last day" optional :error="form.errors.until"
                    ><input :id="id" v-model="form.until" type="date" class="input" :min="form.day"
                /></Field>
                <Field v-slot="{ id }" label="Time" optional :error="form.errors.time"
                    ><input :id="id" v-model="form.time" type="time" class="input"
                /></Field>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <Field v-slot="{ id }" label="For a trip" optional
                    ><select :id="id" v-model="form.trip_id" class="input">
                        <option :value="null">No trip</option>
                        <option v-for="t in trips" :key="t.id" :value="t.id">{{ t.label }}</option>
                    </select></Field
                >
                <Field v-slot="{ id }" label="For a person" optional
                    ><select :id="id" v-model="form.user_id" class="input">
                        <option :value="null">Everyone</option>
                        <option v-for="p in team" :key="p.id" :value="p.id">{{ p.name }}</option>
                    </select></Field
                >
            </div>
            <Field v-slot="{ id }" label="Note" optional>
                <textarea :id="id" v-model="form.note" class="input" rows="2" maxlength="1000" />
            </Field>
            <label v-if="!item" class="flex items-center gap-2.5 text-[13px]"
                ><input v-model="form.also_task" type="checkbox" class="check" />Also add it to the pending tasks</label
            >
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="event-form" class="btn btn-cta" :disabled="form.processing">{{ item ? 'Save' : 'Add it' }}</button></template
        >
    </Modal>
</template>
