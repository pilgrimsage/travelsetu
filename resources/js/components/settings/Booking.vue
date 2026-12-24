<script setup>
import { computed, ref } from 'vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Field from '@/components/ui/Field.vue';
import { date, plural } from '@/lib/format';
import { embedCode } from '@/lib/embed';
import { useSection } from '@/lib/settings';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const { form, save, error } = useSection('booking', props.desk.rules);
const days = [
    [1, 'Mon'],
    [2, 'Tue'],
    [3, 'Wed'],
    [4, 'Thu'],
    [5, 'Fri'],
    [6, 'Sat'],
    [0, 'Sun'],
];
const reminders = { 48: '2 days before', 24: '1 day before', 3: '3 hours before', 1: '1 hour before' };
const flip = (key, value) => {
    const list = form.values[key];
    form.values[key] = list.includes(value) ? list.filter((v) => v !== value) : [...list, value];
};

const closing = ref({ from: '', to: '' });
/** Close one day, or every day up to and including the last one. */
function close(from, to) {
    if (!from) return;
    const list = new Set(form.values.closed_dates);
    const last = to && to > from ? to : from;
    for (let day = new Date(`${from}T00:00:00Z`), i = 0; i < 60; i++, day.setUTCDate(day.getUTCDate() + 1)) {
        const key = day.toISOString().slice(0, 10);
        if (key > last) break;
        list.add(key);
    }
    form.values.closed_dates = [...list].sort();
    closing.value = { from: '', to: '' };
}
const holidays = computed(() =>
    props.desk.holidays.filter((h) => h.kind !== 'festival' && !form.values.closed_dates.includes(h.date)).slice(0, 8),
);
const perDay = computed(() => {
    const minutes = (time) => (time ? Number(time.slice(0, 2)) * 60 + Number(time.slice(3)) : 0);
    const v = form.values;
    const step = Number(v.slot_minutes) + Number(v.gap_minutes);
    let count = 0;
    for (let at = minutes(v.opens_at); at + Number(v.slot_minutes) <= minutes(v.closes_at) && step > 0; at += step)
        if (!v.lunch_from || at + Number(v.slot_minutes) <= minutes(v.lunch_from) || at >= minutes(v.lunch_to)) count++;

    return count;
});
</script>

<template>
    <div class="grid items-start gap-3 xl:grid-cols-[minmax(0,1fr)_300px]">
        <SettingsCard
            title="When travellers can book a call"
            sub="AI offers these times in chats, and your booking page shows them."
            :form="form"
            :disabled="!checks"
            @save="save"
        >
            <Field label="Days" :error="error('working_days')"
                ><div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="[day, label] in days"
                        :key="day"
                        type="button"
                        class="chip min-w-12 justify-center"
                        :class="{ on: form.values.working_days.includes(day) }"
                        :aria-pressed="form.values.working_days.includes(day)"
                        @click="flip('working_days', day)"
                    >
                        {{ label }}
                    </button>
                </div></Field
            >
            <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-4">
                <Field v-slot="{ id }" label="Opens at" :error="error('opens_at')"
                    ><input :id="id" v-model="form.values.opens_at" type="time" class="input"
                /></Field>
                <Field v-slot="{ id }" label="Closes at" :error="error('closes_at')"
                    ><input :id="id" v-model="form.values.closes_at" type="time" class="input"
                /></Field>
                <Field v-slot="{ id }" label="Break from" :error="error('lunch_from')"
                    ><input :id="id" v-model="form.values.lunch_from" type="time" class="input"
                /></Field>
                <Field v-slot="{ id }" label="Break to" :error="error('lunch_to')"
                    ><input :id="id" v-model="form.values.lunch_to" type="time" class="input"
                /></Field>
                <Field v-slot="{ id }" label="One call takes" :error="error('slot_minutes')"
                    ><select :id="id" v-model.number="form.values.slot_minutes" class="input">
                        <option v-for="m in [15, 20, 30, 45, 60, 90]" :key="m" :value="m">{{ m }} minutes</option>
                    </select></Field
                >
                <Field v-slot="{ id }" label="Free time after" :error="error('gap_minutes')"
                    ><select :id="id" v-model.number="form.values.gap_minutes" class="input">
                        <option v-for="m in [0, 5, 10, 15, 30]" :key="m" :value="m">{{ m ? `${m} minutes` : 'None' }}</option>
                    </select></Field
                >
                <Field v-slot="{ id }" label="Soonest" :error="error('earliest_hours')"
                    ><select :id="id" v-model.number="form.values.earliest_hours" class="input">
                        <option
                            v-for="(label, h) in { 0: 'Right away', 2: 'In 2 hours', 4: 'In 4 hours', 24: 'Next day', 48: 'In 2 days' }"
                            :key="h"
                            :value="Number(h)"
                        >
                            {{ label }}
                        </option>
                    </select></Field
                >
                <Field v-slot="{ id }" label="Latest" :error="error('latest_days')"
                    ><select :id="id" v-model.number="form.values.latest_days" class="input">
                        <option v-for="d in [7, 14, 30, 60, 90]" :key="d" :value="d">{{ d }} days ahead</option>
                    </select></Field
                >
            </div>
            <Field class="mt-4" label="How you can meet" :error="error('meeting_types')"
                ><div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="(label, key) in desk.kinds"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: form.values.meeting_types.includes(key) }"
                        :aria-pressed="form.values.meeting_types.includes(key)"
                        @click="flip('meeting_types', key)"
                    >
                        {{ label }}
                    </button>
                </div></Field
            >
            <Field
                class="mt-4"
                label="Reminders to the traveller"
                :error="error('reminder_hours')"
                hint="If someone misses a call, they get one message to pick a new time. After that it is yours."
                ><div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="(label, h) in reminders"
                        :key="h"
                        type="button"
                        class="chip"
                        :class="{ on: form.values.reminder_hours.includes(Number(h)) }"
                        :aria-pressed="form.values.reminder_hours.includes(Number(h))"
                        @click="flip('reminder_hours', Number(h))"
                    >
                        {{ label }}
                    </button>
                </div></Field
            >
            <Field class="mt-4" label="Days you are closed" :error="error('closed_dates')">
                <div v-if="form.values.closed_dates.length" class="mb-2 flex flex-wrap gap-1.5">
                    <span v-for="day in form.values.closed_dates" :key="day" class="badge tone-gray"
                        >{{ date(day)
                        }}<button type="button" :aria-label="`Open again on ${date(day)}`" @click="flip('closed_dates', day)">
                            <Icon name="x" :size="11" /></button
                    ></span>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <input v-model="closing.from" type="date" class="input input-sm !w-auto" aria-label="First closed day" /><span
                        class="hint"
                        >to</span
                    ><input
                        v-model="closing.to"
                        type="date"
                        class="input input-sm !w-auto"
                        aria-label="Last closed day"
                        :min="closing.from"
                    /><button type="button" class="btn btn-soft btn-sm" :disabled="!closing.from" @click="close(closing.from, closing.to)">
                        Add
                    </button>
                </div>
                <div v-if="holidays.length" class="mt-2.5 flex flex-wrap items-center gap-1.5">
                    <span class="hint">Public holidays:</span
                    ><button v-for="h in holidays" :key="h.date + h.name" type="button" class="chip" @click="close(h.date, h.until)">
                        <Icon name="plus" :size="12" />{{ h.name }}, {{ date(h.date) }}
                    </button>
                </div>
            </Field>
        </SettingsCard>
        <aside class="card">
            <h2 class="h3">Your booking page</h2>
            <p class="sub mt-0.5">Travellers pick a free time themselves. It shows up in your calendar at once.</p>
            <a :href="desk.link" target="_blank" rel="noopener" class="link mt-3 block truncate text-[12.5px]">{{ desk.link }}</a>
            <div class="mt-2.5 flex flex-wrap gap-2">
                <CopyButton :text="desk.link" class="btn btn-soft btn-sm" label="Copy link" /><a
                    :href="desk.link"
                    target="_blank"
                    rel="noopener"
                    class="btn btn-ghost btn-sm"
                    >Open</a
                ><CopyButton
                    :text="embedCode(desk.link, 'Book a meeting')"
                    class="btn btn-ghost btn-sm"
                    label="Copy code for your website"
                />
            </div>
            <p class="hint mt-4 border-t border-line pt-3">With these hours you can take {{ plural(perDay, 'call') }} a day.</p>
        </aside>
    </div>
</template>
