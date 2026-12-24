<script setup>
import { ref } from 'vue';
import AppointmentForm from '@/components/calendar/AppointmentForm.vue';
import AppointmentRow from '@/components/calendar/AppointmentRow.vue';
import TaskForm from '@/components/tasks/TaskForm.vue';
import TaskList from '@/components/tasks/TaskList.vue';
import Empty from '@/components/ui/Empty.vue';
import { can, MAKE } from '@/lib/access';
import { dateTime } from '@/lib/format';

defineProps({ lead: { type: Object, required: true }, data: { type: Object, required: true }, options: { type: Object, required: true } });
const booking = ref(false);
const moving = ref(null);
const adding = ref(false);
const states = {
    pending: ['Planned', 'amber'],
    sent: ['Sent', 'green'],
    done: ['Done', 'green'],
    cancelled: ['Not needed', 'gray'],
    skipped: ['Skipped', 'gray'],
    failed: ['Not sent', 'red'],
    sending: ['Going out', 'blue'],
};
</script>

<template>
    <div class="grid items-start gap-4 lg:grid-cols-2">
        <section class="card">
            <header class="mb-1 flex items-center justify-between">
                <h2 class="h3">Calls and visits</h2>
                <button v-if="can('calendar', MAKE)" type="button" class="btn btn-soft btn-sm" @click="booking = true">
                    <Icon name="calendar-plus" :size="14" />Book
                </button>
            </header>
            <Empty
                v-if="!data.appointments.length"
                small
                icon="calendar-event"
                title="Nothing booked"
                text="Offer a free call. Travellers can change the time from their own link."
            />
            <ul v-else>
                <AppointmentRow v-for="a in data.appointments" :key="a.id" :item="a" @move="(a) => (moving = a)" />
            </ul>
        </section>
        <section class="card">
            <header class="mb-1 flex items-center justify-between">
                <h2 class="h3">Tasks and reminders</h2>
                <button type="button" class="btn btn-soft btn-sm" @click="adding = true"><Icon name="plus" :size="14" />Add</button>
            </header>
            <Empty v-if="!data.tasks.length" small icon="checklist" title="No open task" /><TaskList v-else :tasks="data.tasks" />
        </section>
        <section class="card lg:col-span-2">
            <h2 class="h3">Reminders to the traveller</h2>
            <p class="hint mb-1">They start when we write last and stop the moment they answer.</p>
            <Empty v-if="!data.follow_ups.length" small icon="clock" title="No reminder is planned" />
            <ul v-else class="rows">
                <li v-for="f in data.follow_ups" :key="f.id">
                    <span class="flex items-center gap-2.5"
                        ><Icon :name="f.mode === 'manual' ? 'phone' : 'bolt'" :size="16" class="text-ink3" /><span
                            ><span class="block font-medium">{{ f.label }}</span
                            ><span v-if="f.reason" class="hint">{{ f.reason }}</span></span
                        ></span
                    ><span class="flex items-center gap-2"
                        ><span class="hint">{{ dateTime(f.at) }}</span
                        ><span class="badge" :class="`tone-${states[f.status]?.[1]}`">{{ states[f.status]?.[0] ?? f.status }}</span></span
                    >
                </li>
            </ul>
        </section>
        <AppointmentForm v-model:open="booking" :lead="lead" :team="options.team" />
        <AppointmentForm :open="moving !== null" :appointment="moving" @update:open="moving = null" />
        <TaskForm v-model:open="adding" :lead-id="lead.id" :team="options.team" />
    </div>
</template>
