<script setup>
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import ConfirmBooking from '@/components/bookings/ConfirmBooking.vue';
import Empty from '@/components/ui/Empty.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can, MAKE } from '@/lib/access';
import { date, money, people } from '@/lib/format';
import { itemKinds } from '@/lib/words';

defineProps({ lead: { type: Object, required: true }, data: { type: Object, required: true } });
const confirming = ref(false);
</script>

<template>
    <div class="flex flex-col gap-4">
        <section v-if="data.proposal" class="card">
            <Empty
                icon="briefcase"
                title="Not booked yet"
                text="When they say yes, confirm here. It makes the trip, asks for the advance and starts the supplier list."
                ><button v-if="can('leads', MAKE)" type="button" class="btn btn-cta" @click="confirming = true">
                    They said yes
                </button></Empty
            >
            <ConfirmBooking v-model:open="confirming" :lead="lead" :proposal="data.proposal" />
        </section>
        <section v-else-if="!data.trips.length" class="card">
            <Empty icon="briefcase" title="No booking" text="Open the lead again to make a booking." />
        </section>
        <section v-for="trip in data.trips" :key="trip.id" class="card">
            <header class="mb-3 flex flex-wrap items-center gap-3">
                <div class="mr-auto">
                    <h2 class="h3">{{ trip.title }}</h2>
                    <p class="hint">
                        {{ trip.ref }}, {{ date(trip.starts_on) }} to {{ date(trip.ends_on) }}, {{ people(trip.adults, trip.children) }}
                    </p>
                </div>
                <StatusBadge set="tripStatus" :value="trip.status" /><Link
                    :href="route('bookings.show', trip.id)"
                    class="btn btn-ghost btn-sm"
                    >Open the booking</Link
                >
            </header>
            <p v-if="trip.cancel_reason" class="mb-3 rounded-xl bg-red-bg px-3.5 py-2 text-[13px] text-red">
                Cancelled: {{ trip.cancel_reason }}
            </p>
            <ul class="rows">
                <li v-for="item in trip.items" :key="item.id">
                    <span class="flex items-center gap-3"
                        ><span class="flex size-9 items-center justify-center rounded-xl bg-g50 text-brand"
                            ><Icon :name="itemKinds[item.kind]?.icon ?? 'briefcase'" :size="17" /></span
                        ><span
                            ><span class="block font-medium">{{ item.name }}</span
                            ><span class="hint"
                                >{{ item.vendor ?? 'No supplier yet' }}{{ item.reference ? `, ${item.reference}` : '' }}</span
                            ></span
                        ></span
                    ><StatusBadge set="itemStatus" :value="item.status" />
                </li>
            </ul>
            <p v-if="!trip.items.length" class="hint">No supplier was added yet.</p>
            <p class="mt-3 text-right text-[13px]">
                Trip price <b class="num">{{ money(trip.total, trip.currency) }}</b>
            </p>
        </section>
    </div>
</template>
