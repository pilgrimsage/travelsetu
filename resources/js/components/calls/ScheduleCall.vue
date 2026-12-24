<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { addDays, clock, localInput, shortDate, today } from '@/lib/format';

const props = defineProps({
    lead: { type: Object, required: true },
    team: { type: Array, default: () => [] },
    aims: { type: Array, required: true },
    busy: { type: Array, default: null },
    stage: { type: String, default: null },
});
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ by: 'ai', user_id: null, when: '2h', at: '', aim: '', note: '' });
watch(open, (isOpen) => {
    if (!isOpen) return;
    form.reset();
    form.clearErrors();
    Object.assign(form, {
        aim: props.aims[0],
        user_id: props.lead.agent?.id ?? props.team[0]?.id ?? null,
        at: `${addDays(today(), 1)}T11:00`,
    });
    if (isLate.value) form.when = 'tomorrow';
});

const time = computed(() => {
    const inHours = (hours) => localInput(new Date(Date.now() + hours * 3600000).toISOString());

    return { '2h': inHours(2), '5h': inHours(5), tomorrow: `${addDays(today(), 1)}T10:00`, pick: form.at }[form.when];
});
const hour = computed(() => time.value?.slice(11));
const isBusy = computed(() => props.busy && hour.value >= props.busy[0] && hour.value < props.busy[1]);
const isLate = computed(() => form.by === 'ai' && (hour.value < '10:00' || hour.value >= '19:00'));
const save = () =>
    form
        .transform((data) => ({
            lead_id: props.lead.id,
            by: data.by,
            user_id: data.by === 'human' ? data.user_id : null,
            at: time.value,
            aim: data.aim,
            brief: data.note || null,
            stage: props.stage,
        }))
        .post(route('calls.store'), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <Modal
        v-model:open="open"
        :title="`Call ${lead.name}`"
        sub="AI says who it is and asks if it may record before it starts."
        width="500px"
    >
        <form id="call-form" class="flex flex-col gap-4" @submit.prevent="save">
            <fieldset>
                <legend class="label">Who calls?</legend>
                <div class="grid grid-cols-2 gap-2">
                    <label
                        v-for="[key, label, icon] in [
                            ['ai', 'AI voice', 'sparkles'],
                            ['human', 'Someone in the team', 'headset'],
                        ]"
                        :key="key"
                        class="flex cursor-pointer items-center gap-2.5 rounded-xl border px-3 py-2.5 text-[13px] font-medium"
                        :class="form.by === key ? 'border-g500 bg-g50 text-brand' : 'border-line'"
                        ><input v-model="form.by" type="radio" name="by" :value="key" class="sr-only" /><Icon :name="icon" />{{
                            label
                        }}</label
                    >
                </div>
            </fieldset>
            <Field v-if="form.by === 'human'" v-slot="{ id }" label="Who?" :error="form.errors.user_id"
                ><select :id="id" v-model="form.user_id" class="input">
                    <option v-for="p in team" :key="p.id" :value="p.id">{{ p.name }}</option>
                </select></Field
            >
            <fieldset>
                <legend class="label">When?</legend>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="[key, label] in [
                            ['2h', 'In 2 hours'],
                            ['5h', 'In 5 hours'],
                            ['tomorrow', 'Tomorrow, 10 AM'],
                            ['pick', 'Pick a time'],
                        ]"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: form.when === key }"
                        @click="form.when = key"
                    >
                        {{ label }}
                    </button>
                </div>
                <input v-if="form.when === 'pick'" v-model="form.at" type="datetime-local" class="input mt-2" aria-label="Date and time" />
                <p v-if="form.errors.at" class="error">{{ form.errors.at }}</p>
                <p v-if="isLate" class="mt-2 text-[12.5px] text-amber">
                    AI only calls between 10 AM and 7 PM. Pick another time or choose a person.
                </p>
                <p v-else-if="isBusy" class="mt-2 text-[12.5px] text-amber">
                    They asked not to be called between {{ clock(busy[0]) }} and {{ clock(busy[1]) }}.
                </p>
            </fieldset>
            <fieldset>
                <legend class="label">What should the call do?</legend>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="aim in aims"
                        :key="aim"
                        type="button"
                        class="chip"
                        :class="{ on: form.aim === aim }"
                        @click="form.aim = aim"
                    >
                        {{ aim }}
                    </button>
                </div>
                <input v-model="form.aim" class="input mt-2" aria-label="Aim of the call" maxlength="200" />
            </fieldset>
            <Field v-slot="{ id }" label="Anything the caller must know" optional>
                <textarea :id="id" v-model="form.note" class="input" rows="2" />
            </Field>
            <p class="panel text-[13px]">
                <Icon name="phone-call" :size="15" class="mr-1.5 inline text-g500" />{{
                    form.by === 'ai' ? 'AI' : (team.find((p) => p.id === form.user_id)?.name ?? 'Someone')
                }}
                calls {{ lead.name.split(' ')[0] }} on {{ time ? `${shortDate(time.slice(0, 10))} at ${clock(hour)}` : '' }} to
                {{ form.aim.toLowerCase() }}.
            </p>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="call-form" class="btn btn-cta" :disabled="form.processing || isLate || !form.aim">
                Plan the call
            </button></template
        >
    </Modal>
</template>
