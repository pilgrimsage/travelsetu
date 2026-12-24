<script setup>
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import Avatar from '@/components/ui/Avatar.vue';
import Empty from '@/components/ui/Empty.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Pager from '@/components/ui/Pager.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import Stat from '@/components/ui/Stat.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { date, daysUntil, number, people, plural } from '@/lib/format';
import { setQuery, withQuery } from '@/lib/query';
import { itemKinds, itemStatus } from '@/lib/words';

defineProps({ show: String, q: String, amounts: Object, trips: Object });
const tabs = {
    all: 'All',
    pending: 'Booking pending',
    done: 'Booking done',
    tour: 'On tour',
    waiting: 'Waiting on advance',
    finished: 'Finished',
};
const opened = ref(new Set());
const flip = (id) => (opened.value = new Set(opened.value.has(id) ? [...opened.value].filter((x) => x !== id) : [...opened.value, id]));
const leaves = (trip) => {
    const days = daysUntil(trip.starts_on);

    return trip.status === 'travelling'
        ? `back on ${date(trip.ends_on)}`
        : days > 0
          ? `leaves ${date(trip.starts_on)}, in ${plural(days, 'day')}`
          : date(trip.starts_on);
};
const icon = { confirmed: 'check', requested: 'clock', pending: 'x' };
</script>

<template>
    <PageHead title="Bookings" sub="A trip lands here when the advance is paid. Book each part with your supplier, then tick it off.">
        <SearchBox class="w-full sm:w-60" placeholder="Traveller, trip or number" :value="q" @search="(q) => setQuery({ q })" />
    </PageHead>
    <div class="mb-4 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
        <Stat
            label="Trips in booking"
            :value="number(amounts.all)"
            text="the advance is paid"
            icon="briefcase"
            tone="green"
            :href="withQuery({ show: null })"
            :active="show === 'all'"
        />
        <Stat
            label="Booking pending"
            :value="number(amounts.pending)"
            text="something is still to book"
            icon="alert-circle"
            tone="amber"
            :href="withQuery({ show: 'pending' })"
            :active="show === 'pending'"
        />
        <Stat
            label="Booking done"
            :value="number(amounts.done)"
            text="every part is confirmed"
            icon="circle-check"
            tone="green"
            :href="withQuery({ show: 'done' })"
            :active="show === 'done'"
        />
        <Stat
            label="Waiting on advance"
            :value="number(amounts.waiting)"
            text="not in booking yet"
            icon="clock"
            tone="gray"
            :href="withQuery({ show: 'waiting' })"
            :active="show === 'waiting'"
        />
    </div>
    <nav class="seg mb-4" aria-label="Show">
        <button
            v-for="(label, key) in tabs"
            :key="key"
            type="button"
            :class="{ on: show === key }"
            @click="setQuery({ show: key === 'all' ? null : key })"
        >
            {{ label }}<span class="num text-mut">{{ amounts[key] }}</span>
        </button>
    </nav>

    <section v-if="!trips.data.length" class="card">
        <Empty
            icon="briefcase"
            :title="q ? 'Nothing matches' : 'No trip here'"
            :text="q ? 'Try another name.' : 'Confirm a booking on a lead. It moves here once the advance is paid.'"
        />
    </section>
    <article v-for="trip in trips.data" :key="trip.id" class="card card-flush mb-3">
        <div class="flex flex-wrap items-center gap-x-4 gap-y-3 px-4 py-3.5 sm:px-5">
            <button
                type="button"
                class="btn-plain text-mut hover:text-brand"
                :aria-expanded="opened.has(trip.id)"
                :aria-label="`Show what ${trip.customer.name} needs`"
                @click="flip(trip.id)"
            >
                <Icon name="chevron-right" class="transition-transform" :class="opened.has(trip.id) && 'rotate-90'" />
            </button>
            <Avatar :name="trip.customer.name" />
            <div class="min-w-0 flex-1 basis-48">
                <Link :href="route('bookings.show', trip.id)" class="text-[14px] font-semibold hover:text-brand">{{
                    trip.customer.name
                }}</Link>
                <p class="hint">{{ trip.title }}, {{ leaves(trip) }}, {{ people(trip.adults, trip.children) }}</p>
            </div>
            <ul class="flex flex-wrap items-center gap-1.5">
                <li
                    v-for="item in trip.items"
                    :key="item.id"
                    class="badge"
                    :class="`tone-${itemStatus[item.status].tone}`"
                    :title="`${item.name}: ${itemStatus[item.status].label}`"
                >
                    <Icon :name="icon[item.status]" :size="12" />{{ itemKinds[item.kind].label }}
                </li>
            </ul>
            <StatusBadge
                v-if="['travelling', 'awaiting_advance', 'completed'].includes(trip.status)"
                set="tripStatus"
                :value="trip.status"
            />
            <span class="text-[12.5px] font-semibold whitespace-nowrap text-ink3">{{
                trip.of ? `${trip.done} of ${trip.of} done` : 'Nothing listed'
            }}</span>
            <Link
                :href="route('bookings.show', trip.id)"
                class="btn btn-sm"
                :class="trip.done < trip.of || !trip.of ? 'btn-cta' : 'btn-ghost'"
                >Open</Link
            >
        </div>
        <ul v-if="opened.has(trip.id)" class="border-t border-line bg-soft/60 px-5 py-2 text-[13px]">
            <li
                v-for="item in trip.items"
                :key="item.id"
                class="flex flex-wrap items-center gap-3 border-b border-line py-2.5 last:border-0"
            >
                <Icon :name="itemKinds[item.kind].icon" :size="17" class="text-ink3" /><b class="font-medium">{{ item.name }}</b
                ><span class="hint mr-auto">{{
                    [
                        item.vendor,
                        item.reference && `reference ${item.reference}`,
                        item.on && date(item.on),
                        item.files && plural(item.files, 'file'),
                    ]
                        .filter(Boolean)
                        .join(', ') || 'No supplier yet'
                }}</span
                ><StatusBadge set="itemStatus" :value="item.status" />
            </li>
            <li v-if="!trip.items.length" class="hint py-2.5">
                Nothing is listed yet. Open the trip and add the hotel, the car and the permit.
            </li>
        </ul>
    </article>
    <Pager :page="trips" word="trips" />
</template>
