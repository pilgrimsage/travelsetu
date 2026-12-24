<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { today } from '@/lib/format';
import { getJson } from '@/lib/http';

/** Books a call or visit in a free slot, or moves one. */
const props = defineProps({
    lead: { type: Object, default: null },
    appointment: { type: Object, default: null },
    team: { type: Array, default: () => [] },
    onDay: { type: String, default: null },
    startsAt: { type: String, default: null },
});
const open = defineModel('open', { type: Boolean, default: false });
const kinds = { whatsapp_call: 'WhatsApp call', video_call: 'Video call', phone_call: 'Phone call', office_visit: 'Office visit' };
const day = ref(today());
const slots = ref([]);
const next = ref([]);
const loading = ref(false);
const form = useForm({ title: '', kind: 'whatsapp_call', starts_at: null, user_id: null, meeting_link: '', note: '', tell: true });

async function load() {
    loading.value = true;
    const data = await getJson(route('appointments.slots', { date: day.value })).catch(() => ({ day: [], next: [] }));
    [slots.value, next.value, loading.value] = [data.day, data.next, false];
}
watch(open, (isOpen) => {
    if (!isOpen) return;
    form.reset();
    form.clearErrors();
    day.value = props.onDay ?? today();
    Object.assign(form, {
        title: props.appointment?.title ?? (props.lead?.destination ? `${props.lead.destination} trip` : 'Travel plans'),
        starts_at: props.startsAt,
        user_id: props.lead?.agent?.id ?? props.team[0]?.id ?? null,
    });
    load();
});
watch(day, load);

function save() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    props.appointment
        ? form.transform((data) => ({ starts_at: data.starts_at })).patch(route('appointments.update', props.appointment.id), options)
        : form
              .transform((data) => ({ ...data, lead_id: props.lead?.id ?? null, meeting_link: data.meeting_link || null }))
              .post(route('appointments.store'), options);
}
</script>

<template>
    <Modal
        v-model:open="open"
        :title="appointment ? 'Move the appointment' : 'Book a call or visit'"
        :sub="lead ? `With ${lead.name}` : ''"
        width="540px"
    >
        <form id="appointment-form" class="flex flex-col gap-4" @submit.prevent="save">
            <template v-if="!appointment">
                <Field v-slot="{ id }" label="About" :error="form.errors.title"
                    ><input :id="id" v-model="form.title" class="input" required
                /></Field>
                <div class="grid gap-3 sm:grid-cols-2">
                    <Field v-slot="{ id }" label="How"
                        ><select :id="id" v-model="form.kind" class="input">
                            <option v-for="(label, key) in kinds" :key="key" :value="key">{{ label }}</option>
                        </select></Field
                    >
                    <Field v-if="team.length" v-slot="{ id }" label="Who takes it"
                        ><select :id="id" v-model="form.user_id" class="input">
                            <option v-for="p in team" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </select></Field
                    >
                </div>
            </template>
            <Field v-slot="{ id }" label="Day"><input :id="id" v-model="day" type="date" class="input" :min="today()" /></Field>
            <fieldset>
                <legend class="label">Time</legend>
                <p v-if="loading" class="hint">Looking for free times…</p>
                <div v-else-if="slots.length" class="grid grid-cols-3 gap-2 sm:grid-cols-5">
                    <button
                        v-for="s in slots"
                        :key="s.at"
                        type="button"
                        class="chip justify-center"
                        :class="[form.starts_at === s.at && 'on', !s.free && 'cursor-not-allowed line-through opacity-45']"
                        :disabled="!s.free"
                        @click="form.starts_at = s.at"
                    >
                        {{ s.time }}
                    </button>
                </div>
                <p v-else class="hint">Closed that day.</p>
                <div v-if="next.length" class="mt-3">
                    <p class="hint mb-1.5">Next free times</p>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="s in next.slice(0, 4)"
                            :key="s.at"
                            type="button"
                            class="chip"
                            :class="{ on: form.starts_at === s.at }"
                            @click="form.starts_at = s.at"
                        >
                            {{ s.label }}
                        </button>
                    </div>
                </div>
                <p v-if="form.errors.starts_at" class="error">{{ form.errors.starts_at }}</p>
            </fieldset>
            <template v-if="!appointment">
                <Field v-if="form.kind === 'video_call'" v-slot="{ id }" label="Meeting link" optional :error="form.errors.meeting_link"
                    ><input :id="id" v-model="form.meeting_link" type="url" class="input" placeholder="https://"
                /></Field>
                <label v-if="lead" class="flex items-center gap-2.5 text-[13px]"
                    ><input v-model="form.tell" type="checkbox" class="check" />Tell {{ lead.name.split(' ')[0] }} now, with a link to
                    change the time</label
                >
            </template>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="appointment-form" class="btn btn-cta" :disabled="form.processing || !form.starts_at">
                {{ appointment ? 'Move it' : 'Book it' }}
            </button></template
        >
    </Modal>
</template>
