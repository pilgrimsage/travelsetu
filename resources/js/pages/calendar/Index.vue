<script setup>
import { computed, reactive, ref, watch } from 'vue';
import AppointmentForm from '@/components/calendar/AppointmentForm.vue';
import AppointmentRow from '@/components/calendar/AppointmentRow.vue';
import EntryRow from '@/components/calendar/EntryRow.vue';
import EventForm from '@/components/calendar/EventForm.vue';
import MonthCards from '@/components/calendar/MonthCards.vue';
import MonthGrid from '@/components/calendar/MonthGrid.vue';
import TripCard from '@/components/calendar/TripCard.vue';
import TaskForm from '@/components/tasks/TaskForm.vue';
import TaskList from '@/components/tasks/TaskList.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Empty from '@/components/ui/Empty.vue';
import Menu from '@/components/ui/Menu.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Stat from '@/components/ui/Stat.vue';
import { Link } from '@inertiajs/vue3';
import { can, MAKE } from '@/lib/access';
import { byDay, kinds } from '@/lib/calendar';
import { ago, date, longDate, money, monthName, number, plural, shortDate, today, weekday } from '@/lib/format';
import { getJson } from '@/lib/http';
import { setQuery } from '@/lib/query';

const props = defineProps({
    view: String,
    on: String,
    from: String,
    to: String,
    first: String,
    last: String,
    step: Object,
    mode: String,
    overlay: Boolean,
    country: String,
    countries: Object,
    types: Object,
    entries: Array,
    tiles: Object,
    holidays: Array,
    nextFestival: Object,
    trips: Object,
    tasks: Array,
    openTasks: Number,
    appointments: Array,
    days: Array,
    departures: Array,
    options: Object,
    bookingPage: String,
});
const views = { day: 'Day', week: 'Week', month: 'Month' };
const long = { quarter: 'Quarter', half: '6 months', year: 'Year', custom: 'Range' };
const mayAdd = computed(() => can('calendar', MAKE));
const isCountry = computed(() => props.mode === 'country');
const only = ref('all');
const picked = ref(props.on >= props.from && props.on <= props.to ? props.on : null);
const inPeriod = (item) => item.until >= props.from && item.date <= props.to;
const shown = computed(() =>
    isCountry.value && !props.overlay ? [] : props.entries.filter((e) => only.value === 'all' || e.type === only.value),
);
const marks = computed(() => (isCountry.value ? props.holidays : []));
const amount = (type) => props.entries.filter((e) => inPeriod(e) && (type === 'all' || e.type === type)).length;
const label = computed(() => {
    if (props.view === 'day') return longDate(props.on);
    if (props.view === 'month') return monthName(props.from);
    if (props.view === 'year') return props.from.slice(0, 4);

    return `${shortDate(props.from)} to ${date(props.to)}`;
});
const custom = reactive({ from: props.from, to: props.to });
const go = (changes) => setQuery({ from: null, to: null, ...changes });
const setView = (view) =>
    view === 'custom'
        ? setQuery({ view, from: props.from, to: props.to })
        : go({ view: view === 'month' ? null : view, on: picked.value ?? props.on });
const goCustom = () => custom.from && custom.to && setQuery({ view: 'custom', from: custom.from, to: custom.to });
watch(
    () => [props.from, props.to, props.on],
    () => {
        Object.assign(custom, { from: props.from, to: props.to });
        if (picked.value && (picked.value < props.first || picked.value > props.last))
            picked.value = props.on >= props.from && props.on <= props.to ? props.on : null;
    },
);

/* The chosen day */
const map = computed(() => byDay(props.entries, props.first, props.last));
const closed = computed(() => byDay(props.holidays, props.first, props.last));
const order = [
    ['payments', 'Money due'],
    ['trip', 'Travelling'],
    ['customers', 'Calls and visits'],
    ['enquiries', 'To follow up'],
    ['hotels', 'Hotels'],
    ['transport', 'Transport'],
    ['tasks', 'Tasks'],
    ['employees', 'Team'],
];
const today_ = computed(() => map.value[picked.value] ?? []);
const groups = computed(() =>
    order.map(([type, name]) => [name, today_.value.filter((e) => e.type === type)]).filter(([, items]) => items.length),
);
const guests = computed(() => today_.value.filter((e) => e.type === 'trip').reduce((sum, e) => sum + (e.people ?? 0), 0));
const due = computed(() => today_.value.reduce((sum, e) => sum + (e.amount ?? 0), 0));
const trip = computed(() => props.trips[today_.value.find((e) => e.type === 'trip')?.trip_id] ?? null);
const nextTrip = computed(() => Object.values(props.trips).find((t) => t.is_next) ?? null);

/* Free times for calls */
const day = ref(props.days[0]?.date);
const slots = ref([]);
const loading = ref(false);
async function loadSlots() {
    loading.value = true;
    slots.value = (await getJson(route('appointments.slots', { date: day.value })).catch(() => ({ day: [] }))).day;
    loading.value = false;
}
watch(day, loadSlots, { immediate: true });
watch(() => props.appointments, loadSlots);
const box = reactive({ event: false, item: null, booking: false, slot: null, moving: null, task: false });
const add = (item = null) => Object.assign(box, { event: true, item });
const bookAt = (slot) => Object.assign(box, { booking: true, slot });
</script>

<template>
    <PageHead title="Calendar" sub="Trips, customers, team tasks and important dates, all in one place.">
        <button type="button" class="btn btn-ghost btn-icon" aria-label="Earlier" :disabled="!step" @click="go({ on: step.back })">
            <Icon name="chevron-left" />
        </button>
        <button type="button" class="btn btn-ghost btn-icon" aria-label="Later" :disabled="!step" @click="go({ on: step.next })">
            <Icon name="chevron-right" />
        </button>
        <button
            type="button"
            class="btn btn-ghost btn-sm"
            @click="((picked = today()), go({ on: null, view: view === 'custom' ? null : view === 'month' ? null : view }))"
        >
            <Icon name="calendar-event" :size="15" />Today
        </button>
        <button v-if="mayAdd" type="button" class="btn btn-cta" @click="add()"><Icon name="plus" />Add to the calendar</button>
    </PageHead>

    <p class="hint mb-2">Counting {{ label }}</p>
    <div class="mb-4 grid grid-cols-2 gap-2.5 sm:grid-cols-3 xl:grid-cols-6">
        <Stat label="Trips" :value="number(tiles.trips)" icon="plane" tone="green" /><Stat
            label="Guests"
            :value="number(tiles.guests)"
            icon="users"
            tone="blue"
        /><Stat label="Follow-ups" :value="number(tiles.follow_ups)" icon="phone-call" tone="amber" /><Stat
            label="Departures"
            :value="number(tiles.departures)"
            icon="arrow-up-right"
            tone="purple"
        /><Stat label="Coming home" :value="number(tiles.arrivals)" icon="arrow-down-right" tone="coral" /><Stat
            label="Payments due"
            :value="number(tiles.payments)"
            icon="credit-card"
            tone="green"
        />
    </div>

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_330px]">
        <div class="flex min-w-0 flex-col gap-4">
            <section class="card !px-3 sm:!px-5">
                <div class="mb-3 flex flex-wrap items-center gap-2">
                    <h2 class="h3 mr-auto">{{ label }}</h2>
                    <div class="seg !shadow-none ring-1 ring-line" role="group" aria-label="View">
                        <button v-for="(name, key) in views" :key="key" type="button" :class="{ on: view === key }" @click="setView(key)">
                            {{ name }}
                        </button>
                    </div>
                    <Menu width="160px"
                        ><template #trigger="{ toggle }"
                            ><button
                                type="button"
                                class="btn btn-ghost btn-sm"
                                :class="long[view] && '!bg-g50 !text-brand'"
                                @click.stop="toggle"
                            >
                                {{ long[view] ?? 'Longer' }}<Icon name="chevron-down" :size="14" /></button></template
                        ><template #default="{ close }"
                            ><button
                                v-for="(name, key) in long"
                                :key="key"
                                type="button"
                                class="item"
                                :class="{ on: view === key }"
                                @click="(setView(key), close())"
                            >
                                {{ name }}
                            </button></template
                        ></Menu
                    >
                    <Menu width="220px"
                        ><template #trigger="{ toggle }"
                            ><button
                                type="button"
                                class="btn btn-ghost btn-sm"
                                :class="isCountry && '!bg-g50 !text-brand'"
                                @click.stop="toggle"
                            >
                                <Icon :name="isCountry ? 'world' : 'briefcase'" :size="15" />{{
                                    isCountry ? countries[country] : 'My calendar'
                                }}<Icon name="chevron-down" :size="14" /></button></template
                        ><template #default="{ close }"
                            ><button
                                type="button"
                                class="item"
                                :class="{ on: !isCountry }"
                                @click="(setQuery({ mode: null, overlay: null }), close())"
                            >
                                <Icon name="briefcase" />My calendar
                            </button>
                            <hr />
                            <p class="hint px-3 pb-1">Holidays and festivals</p>
                            <button
                                v-for="(name, code) in countries"
                                :key="code"
                                type="button"
                                class="item"
                                :class="{ on: isCountry && country === code }"
                                @click="(setQuery({ mode: 'country', country: code }), close())"
                            >
                                <Icon name="world" />{{ name }}
                            </button></template
                        ></Menu
                    >
                </div>
                <div v-if="view === 'custom'" class="mb-3 flex items-center gap-2">
                    <input v-model="custom.from" type="date" class="input input-sm w-auto" aria-label="From" @change="goCustom" />to<input
                        v-model="custom.to"
                        type="date"
                        class="input input-sm w-auto"
                        aria-label="To"
                        @change="goCustom"
                    />
                </div>

                <div
                    v-if="isCountry"
                    class="mb-3 flex flex-wrap items-center gap-x-4 gap-y-2 rounded-xl bg-soft px-3.5 py-2.5 text-[12.5px]"
                >
                    <span class="flex items-center gap-1.5"><i class="size-2.5 rounded bg-purple" />Festival</span
                    ><span class="flex items-center gap-1.5"><i class="size-2.5 rounded bg-coral" />Holiday</span>
                    <span class="text-ink3">“Tentative” dates follow the moon. Check them before you promise anything.</span>
                    <label class="ml-auto flex items-center gap-2 font-medium"
                        ><input type="checkbox" class="check" :checked="overlay" @change="setQuery({ overlay: !overlay })" />Show my entries
                        too</label
                    >
                </div>
                <div v-else class="scroll-thin mb-3 flex gap-1.5 overflow-x-auto pb-1">
                    <button type="button" class="chip shrink-0" :class="{ on: only === 'all' }" @click="only = 'all'">
                        All <b class="num">{{ amount('all') }}</b></button
                    ><button
                        v-for="(name, key) in types"
                        :key="key"
                        type="button"
                        class="chip shrink-0"
                        :class="{ on: only === key }"
                        @click="only = only === key ? 'all' : key"
                    >
                        <Icon :name="kinds[key].icon" :size="13" />{{ name }} <b class="num">{{ amount(key) }}</b>
                    </button>
                </div>

                <MonthGrid
                    v-if="view === 'month' || view === 'week'"
                    :first="first"
                    :last="last"
                    :month="view === 'month' ? from.slice(0, 7) : null"
                    :items="shown"
                    :holidays="marks"
                    :picked="picked"
                    :tall="view === 'week'"
                    @pick="(d) => (picked = d)"
                />
                <ul v-else-if="view === 'day'" class="flex flex-col gap-2">
                    <li
                        v-for="h in marks"
                        :key="h.name"
                        class="rounded-xl px-3.5 py-2.5 text-[13px]"
                        :class="h.kind === 'festival' ? 'bg-purple-bg text-purple' : 'bg-coral-bg text-coral-ink'"
                    >
                        <b>{{ h.name }}</b>. {{ h.note }}
                    </li>
                    <EntryRow v-for="e in shown" :key="e.id" :item="e" @edit="add" /><Empty
                        v-if="!shown.length && !marks.length"
                        icon="calendar-event"
                        title="Nothing on this day"
                    />
                </ul>
                <MonthCards
                    v-else
                    :first="from"
                    :last="to"
                    :items="shown"
                    :holidays="marks"
                    :picked="picked"
                    @pick="(d) => (picked = d)"
                    @zoom="(m) => go({ view: null, on: m })"
                />
                <p class="hint mt-3">
                    {{
                        isCountry
                            ? `${plural(holidays.filter(inPeriod).length, 'date')} in ${countries[country]} in this period.`
                            : `${plural(shown.filter(inPeriod).length, 'entry', 'entries')} in this period. Press a day to open it.`
                    }}
                </p>
            </section>

            <div class="grid items-start gap-4 lg:grid-cols-2">
                <section class="card">
                    <header class="mb-1 flex items-center justify-between gap-2">
                        <h2 class="h3">Calls and visits</h2>
                        <button v-if="mayAdd" type="button" class="btn btn-soft btn-sm" @click="bookAt(null)">
                            <Icon name="calendar-plus" :size="14" />Book
                        </button>
                    </header>
                    <Empty
                        v-if="!appointments.length"
                        small
                        icon="calendar-event"
                        title="Nothing booked"
                        text="Share your booking link and travellers pick a free time themselves."
                    />
                    <ul v-else>
                        <AppointmentRow v-for="a in appointments" :key="a.id" :item="a" @move="(a) => (box.moving = a)" />
                    </ul>
                </section>
                <section class="card">
                    <header class="mb-3 flex items-center justify-between gap-2">
                        <h2 class="h3">Free times</h2>
                        <CopyButton :text="bookingPage" class="btn btn-ghost btn-sm" message="Your booking link is copied."
                            >Booking link</CopyButton
                        >
                    </header>
                    <div class="scroll-thin -mx-1 mb-3 flex gap-1.5 overflow-x-auto px-1 pb-1.5">
                        <button
                            v-for="d in days"
                            :key="d.date"
                            type="button"
                            class="flex w-12 shrink-0 flex-col items-center rounded-xl py-1.5 text-[11px] ring-1"
                            :class="
                                day === d.date
                                    ? 'bg-g700 text-white ring-g700'
                                    : d.open
                                      ? 'ring-line hover:ring-g400'
                                      : 'text-mut opacity-60 ring-line'
                            "
                            :aria-pressed="day === d.date"
                            @click="day = d.date"
                        >
                            {{ weekday(d.date) }}<b class="num text-[15px]">{{ Number(d.date.slice(8)) }}</b
                            ><span class="text-[10px]">{{ d.open ? (d.booked ? `${d.booked} set` : 'free') : 'closed' }}</span>
                        </button>
                    </div>
                    <p v-if="loading" class="hint py-6 text-center">Looking…</p>
                    <p v-else-if="!slots.length" class="hint py-6 text-center">You are closed on {{ longDate(day) }}.</p>
                    <div v-else class="grid grid-cols-3 gap-1.5 sm:grid-cols-4">
                        <button
                            v-for="s in slots"
                            :key="s.at"
                            type="button"
                            class="rounded-xl py-2 text-[12px] font-medium ring-1"
                            :class="
                                s.free
                                    ? 'ring-line hover:bg-g50 hover:ring-g400'
                                    : 'cursor-not-allowed bg-soft text-mut line-through ring-transparent'
                            "
                            :disabled="!s.free || !mayAdd"
                            @click="bookAt(s.at)"
                        >
                            {{ s.time }}
                        </button>
                    </div>
                    <p class="hint mt-3">
                        Hours, lunch and closed days are set in
                        <Link v-if="can('settings')" :href="route('settings.show', { tab: 'booking' })" class="link">Settings, Booking</Link
                        ><template v-else>Settings, Booking</template>.
                    </p>
                </section>
            </div>
        </div>

        <aside class="flex flex-col gap-4">
            <section v-if="isCountry" class="card">
                <h2 class="h3">{{ countries[country] }}</h2>
                <p class="hint">
                    {{ plural(holidays.filter((h) => inPeriod(h) && h.kind === 'holiday').length, 'holiday') }},
                    {{ plural(holidays.filter((h) => inPeriod(h) && h.kind === 'festival').length, 'festival') }},
                    {{ holidays.filter((h) => inPeriod(h) && !h.sure).length }} tentative
                </p>
                <p v-if="nextFestival" class="mt-3 rounded-xl bg-purple-bg px-3.5 py-2.5 text-[12.5px] text-purple">
                    <b>Next festival: {{ nextFestival.name }}</b
                    ><br />{{ date(nextFestival.date) }}, {{ ago(nextFestival.date) }}. {{ nextFestival.note }}
                </p>
                <ul class="rows mt-2 text-[12.5px]">
                    <li v-for="h in holidays.filter(inPeriod)" :key="h.date + h.name">
                        <span
                            ><b class="block">{{ h.name }}</b
                            ><span class="hint">{{ h.note }}</span></span
                        ><span class="shrink-0 text-right"
                            >{{ shortDate(h.date) }}<span v-if="!h.sure" class="hint block">tentative</span></span
                        >
                    </li>
                </ul>
                <p v-if="!holidays.filter(inPeriod).length" class="hint py-4">No holiday in this period.</p>
            </section>
            <section v-if="picked" class="card" aria-live="polite">
                <header class="flex items-start justify-between gap-2">
                    <div>
                        <p class="eyebrow">{{ picked === today() ? 'Today' : ago(picked) }}</p>
                        <h2 class="font-serif text-[21px] leading-tight">{{ longDate(picked) }}</h2>
                        <p class="hint">
                            {{
                                [
                                    plural(today_.length, 'entry', 'entries'),
                                    guests ? `${plural(guests, 'person', 'people')} travelling` : null,
                                    due ? `${money(due)} due` : null,
                                ]
                                    .filter(Boolean)
                                    .join(', ')
                            }}
                        </p>
                    </div>
                    <button v-if="mayAdd" type="button" class="btn btn-soft btn-icon" aria-label="Add to this day" @click="add()">
                        <Icon name="plus" :size="16" />
                    </button>
                </header>
                <div v-if="closed[picked]" class="mt-3">
                    <h3 class="eyebrow mb-1">In {{ countries[country] }}</h3>
                    <p v-for="h in closed[picked]" :key="h.name" class="rounded-xl bg-coral-bg px-3 py-2 text-[12.5px] text-coral-ink">
                        <b>{{ h.name }}{{ h.sure ? '' : ' (tentative)' }}</b
                        >. {{ h.note }}
                    </p>
                </div>
                <div v-for="[name, items] in groups" :key="name" class="mt-3">
                    <h3 class="eyebrow mb-1">{{ name }}</h3>
                    <ul class="flex flex-col gap-1.5">
                        <EntryRow v-for="e in items" :key="e.id" :item="e" @edit="add" />
                    </ul>
                </div>
                <Empty v-if="!today_.length" small icon="beach" title="A free day" text="Nothing is planned."
                    ><button v-if="mayAdd" type="button" class="btn btn-ghost btn-sm" @click="add()">Add to this day</button></Empty
                >
            </section>
            <TripCard v-if="trip" :trip="trip" title="Travelling on this day" /><TripCard
                v-else-if="nextTrip"
                :trip="nextTrip"
                title="Next trip to leave"
            />
            <section class="card">
                <header class="mb-1 flex items-center justify-between">
                    <h2 class="h3">Pending tasks</h2>
                    <span class="badge tone-amber">{{ openTasks }} open</span>
                </header>
                <Empty v-if="!tasks.length" small icon="checklist" title="Everything is done" /><TaskList
                    v-else
                    :tasks="tasks"
                    show-lead
                    class="scroll-thin max-h-[420px] overflow-y-auto"
                /><button type="button" class="btn btn-ghost btn-sm mt-2 w-full justify-center" @click="box.task = true">
                    <Icon name="plus" :size="14" />Add a task
                </button>
            </section>
            <section v-if="departures.length" class="card">
                <h2 class="h3 mb-1">Leaving soon</h2>
                <ul class="rows text-[13px]">
                    <li v-for="t in departures" :key="t.id">
                        <span class="min-w-0"
                            ><Link :href="route('bookings.show', t.id)" class="font-medium hover:text-brand"
                                >{{ t.lead }}, {{ t.destination }}</Link
                            ><span class="hint block">{{ shortDate(t.starts_on) }}, {{ ago(t.starts_on) }}</span></span
                        ><span v-if="t.gap_count" class="badge tone-amber" :title="t.gaps.join(', ')">{{ plural(t.gap_count, 'gap') }}</span
                        ><span v-else class="badge tone-green">All booked</span>
                    </li>
                </ul>
            </section>
        </aside>
    </div>

    <EventForm v-model:open="box.event" :item="box.item" :day="picked" :types="types" :team="options.team" :trips="options.trips" />
    <AppointmentForm v-model:open="box.booking" :team="options.team" :on-day="day" :starts-at="box.slot" />
    <AppointmentForm :open="box.moving !== null" :appointment="box.moving" @update:open="box.moving = null" />
    <TaskForm v-model:open="box.task" :team="options.team" :day="picked" />
</template>
