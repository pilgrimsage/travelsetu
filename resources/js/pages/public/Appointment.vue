<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import TimePicker from '@/components/public/TimePicker.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { ask } from '@/lib/confirm';
import ConfirmBox from '@/components/ui/ConfirmBox.vue';
import { longDate, time } from '@/lib/format';

const props = defineProps({
    token: { type: String, required: true },
    canChange: Boolean,
    appointment: { type: Object, required: true },
    days: { type: Array, default: null },
    slots: { type: Array, default: () => [] },
});
const agency = computed(() => usePage().props.agency);

const moving = ref(false);
const form = useForm({ do: '', at: null });
const picker = ref(null);
function startMove() {
    moving.value = true;
    props.days === null && router.reload({ only: ['days'] });
}
function send(action) {
    form.do = action;
    form.post(route('public.appointment.update', props.token), {
        preserveScroll: true,
        onSuccess: () => (moving.value = false),
        onError: () => action === 'move' && picker.value?.again(),
    });
}
const cancel = async () =>
    (await ask('Give up this time?', {
        text: 'Your appointment is cancelled. You can book a new time whenever you like.',
        action: 'Yes, cancel it',
        danger: true,
    })) && send('cancel');

/** A small file that every calendar can open. */
const calendarFile = computed(() => {
    const at = (value) => new Date(value).toISOString().replace(/[-:]|\.\d{3}/g, '');
    const safe = (value) =>
        String(value)
            .replace(/([\\,;])/g, '\\$1')
            .replace(/\n/g, ' ');
    const lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//TravelSetu//EN',
        'BEGIN:VEVENT',
        `UID:${props.token}@travelsetu`,
        `DTSTAMP:${at(new Date())}`,
        `DTSTART:${at(props.appointment.starts_at)}`,
        `DTEND:${at(props.appointment.ends_at)}`,
        `SUMMARY:${safe(`${props.appointment.kind} with ${agency.value.name}`)}`,
        `DESCRIPTION:${safe(props.appointment.link ?? location.href)}`,
        props.appointment.place && `LOCATION:${safe(props.appointment.place)}`,
        'END:VEVENT',
        'END:VCALENDAR',
    ];

    return `data:text/calendar;charset=utf-8,${encodeURIComponent(lines.filter(Boolean).join('\r\n'))}`;
});
const heading = computed(
    () =>
        ({
            proposed: 'Does this time suit you?',
            pending: 'Does this time suit you?',
            confirmed: props.canChange ? 'You are booked' : 'This appointment has passed',
            done: 'Thank you for the talk',
            no_show: 'We missed you',
            cancelled: 'This appointment is cancelled',
        })[props.appointment.status],
);
</script>

<template>
    <PublicLayout width="480px">
        <section class="card text-center sm:!p-8">
            <span class="mx-auto flex size-14 items-center justify-center rounded-2xl" :class="canChange ? 'tone-green' : 'tone-gray'"
                ><Icon :name="appointment.status === 'cancelled' ? 'calendar-off' : 'calendar-check'" :size="26"
            /></span>
            <h1 class="title mt-4">{{ heading }}</h1>
            <p class="mt-3 text-[17px] font-semibold" :class="{ 'text-mut line-through': appointment.status === 'cancelled' }">
                {{ longDate(appointment.starts_at) }}
            </p>
            <p class="num text-[17px]" :class="{ 'text-mut line-through': appointment.status === 'cancelled' }">
                {{ time(appointment.starts_at) }} to {{ time(appointment.ends_at) }}
            </p>
            <p class="mt-1.5 text-ink3">{{ appointment.kind }}{{ appointment.host ? ` with ${appointment.host}` : '' }}</p>
            <p v-if="appointment.place" class="mt-1 text-ink2">{{ appointment.place }}</p>

            <template v-if="canChange">
                <div class="mt-6 flex flex-col gap-2.5">
                    <a v-if="appointment.link" :href="appointment.link" target="_blank" rel="noopener" class="btn btn-solid btn-lg"
                        ><Icon name="external-link" :size="18" />Join the call</a
                    >
                    <button
                        v-if="appointment.status !== 'confirmed'"
                        type="button"
                        class="btn btn-cta btn-lg"
                        :disabled="form.processing"
                        @click="send('confirm')"
                    >
                        Yes, see you then
                    </button>
                    <a v-else :href="calendarFile" download="appointment.ics" class="btn btn-soft btn-lg"
                        ><Icon name="calendar-plus" :size="18" />Add to my calendar</a
                    >
                </div>
                <p v-if="form.errors.form" class="error mt-3" role="alert">{{ form.errors.form }}</p>
                <div v-if="!moving" class="mt-3 flex justify-center gap-2">
                    <button type="button" class="btn btn-plain" @click="startMove">Pick another time</button
                    ><button type="button" class="btn btn-plain" @click="cancel">Cancel it</button>
                </div>
                <div v-else class="mt-6 border-t border-line pt-5 text-left">
                    <h2 class="h3 mb-2">Pick another time</h2>
                    <p v-if="days === null" class="hint">Looking for free times…</p>
                    <TimePicker v-else ref="picker" v-model:at="form.at" :days="days" :slots="slots" :error="form.errors.at" />
                    <div class="mt-5 flex gap-2">
                        <button type="button" class="btn btn-ghost flex-1" @click="moving = false">Keep my time</button
                        ><button type="button" class="btn btn-cta flex-1" :disabled="!form.at || form.processing" @click="send('move')">
                            {{ form.processing ? 'Moving…' : 'Move it' }}
                        </button>
                    </div>
                </div>
            </template>
            <p v-else-if="appointment.status === 'cancelled'" class="mt-4 text-ink2">Write to us if you would like a new time.</p>
        </section>
        <ConfirmBox />
    </PublicLayout>
</template>
