<script setup>
import { Link } from '@inertiajs/vue3';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can } from '@/lib/access';
import { date, money, people, plural, shortDate } from '@/lib/format';

defineProps({ trip: { type: Object, required: true }, title: { type: String, default: 'Trip details' } });
</script>

<template>
    <section class="card">
        <header class="mb-1 flex items-center justify-between">
            <h2 class="h3">{{ title }}</h2>
            <StatusBadge set="tripStatus" :value="trip.status" />
        </header>
        <p class="font-serif text-[21px] leading-tight">{{ trip.title }}</p>
        <p class="hint">{{ trip.ref }}</p>
        <ul
            class="mt-3 flex flex-col text-[13px] [&_svg]:text-g500 [&>li]:flex [&>li]:items-center [&>li]:gap-2.5 [&>li]:border-t [&>li]:border-line [&>li]:py-2"
        >
            <li>
                <Icon name="calendar-event" :size="16" />{{ shortDate(trip.starts_on) }} to {{ date(trip.ends_on) }},
                {{ plural(trip.nights + 1, 'day') }}
            </li>
            <li><Icon name="users" :size="16" />{{ people(trip.adults, trip.children) }}</li>
            <li>
                <Icon name="user" :size="16" />Lead traveller <b>{{ trip.lead }}</b>
            </li>
            <li v-if="trip.owner">
                <Icon name="user-check" :size="16" />Looked after by <b>{{ trip.owner }}</b>
            </li>
            <li v-if="trip.vehicle"><Icon name="car" :size="16" />{{ trip.vehicle }}</li>
            <li>
                <Icon name="building" :size="16" />{{
                    trip.hotels ? `${plural(trip.hotels, 'hotel')}, ${trip.hotels_booked} booked` : 'No hotel yet'
                }}
            </li>
            <li v-if="trip.paid_percent !== null">
                <Icon name="credit-card" :size="16" /><span
                    ><b class="num">{{ money(trip.total, trip.currency) }}</b
                    >, {{ trip.paid_percent }}% paid</span
                >
            </li>
        </ul>
        <Link v-if="can('bookings')" :href="route('bookings.show', trip.id)" class="btn btn-cta mt-3 w-full justify-center"
            >Open the booking</Link
        >
    </section>
</template>
