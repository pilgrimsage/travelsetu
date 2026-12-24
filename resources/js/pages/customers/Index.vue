<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CustomerForm from '@/components/customers/CustomerForm.vue';
import OfferBox from '@/components/customers/OfferBox.vue';
import Avatar from '@/components/ui/Avatar.vue';
import DateRange from '@/components/ui/DateRange.vue';
import Empty from '@/components/ui/Empty.vue';
import Menu from '@/components/ui/Menu.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Pager from '@/components/ui/Pager.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { ago, date, daysUntil, money, number, plural } from '@/lib/format';
import { setQuery } from '@/lib/query';

const props = defineProps({ show: String, segment: String, q: String, range: Object, amounts: Object, segments: Array, customers: Object });
const tabs = { all: ['All customers', 'users'], coming: ['Trip ahead', 'plane'], travelled: ['Back home', 'circle-check'] };
const maker = can('customers', MAKE);
const adding = ref(false);
const offering = ref(false);
const picked = ref(null);
const offer = (customer) => ((picked.value = customer), (offering.value = true));
const now = computed(() => props.segments.find((s) => s.key === props.segment));
const pause = (customer) => router.post(route('customers.pause', customer.id), { paused: !customer.paused }, { preserveScroll: true });
const occasion = (day) => (day.days === 0 ? `${day.kind} today` : `${day.kind} in ${plural(day.days, 'day')}`);
const download = computed(() => route('customers.export') + window.location.search);
</script>

<template>
    <PageHead title="Customers" sub="Everyone who booked with you, over all their trips.">
        <SearchBox class="w-full sm:w-56" placeholder="Name, phone, email or place" :value="q" @search="(q) => setQuery({ q })" />
        <a
            v-if="can('customers', CHECK)"
            :href="download"
            class="btn btn-ghost btn-icon"
            aria-label="Download as Excel"
            title="Download as Excel"
            ><Icon name="download"
        /></a>
        <button v-if="maker" type="button" class="btn btn-cta" @click="adding = true"><Icon name="user-plus" />Add a past customer</button>
    </PageHead>

    <div class="mb-3 flex flex-wrap items-center gap-2">
        <nav class="seg" aria-label="Show">
            <button
                v-for="([label, icon], key) in tabs"
                :key="key"
                type="button"
                :class="{ on: show === key }"
                @click="setQuery({ show: key === 'all' ? null : key })"
            >
                <Icon :name="icon" :size="15" />{{ label }}<span class="num text-mut">{{ number(amounts[key]) }}</span>
            </button>
        </nav>
        <DateRange
            class="sm:ml-auto"
            :range="range"
            :options="{ all: 'All dates', month: 'This month', quarter: 'This quarter', year: 'This year' }"
        />
    </div>
    <div class="mb-4 flex flex-wrap gap-1.5" role="group" aria-label="Segments">
        <button type="button" class="chip" :class="{ on: !segment }" @click="setQuery({ segment: null })">Everyone</button>
        <button
            v-for="s in segments"
            :key="s.key"
            type="button"
            class="chip"
            :class="{ on: segment === s.key }"
            :title="s.why"
            @click="setQuery({ segment: segment === s.key ? null : s.key })"
        >
            <Icon :name="s.icon" :size="14" />{{ s.name }}<span class="num opacity-60">{{ s.count }}</span>
        </button>
    </div>

    <section class="card card-flush">
        <header v-if="now" class="px-5 pt-4 pb-3">
            <h2 class="h3">{{ now.name }}</h2>
            <p class="hint">{{ now.why }}.</p>
        </header>
        <Empty
            v-if="!customers.data.length"
            icon="users"
            :title="q || segment ? 'Nobody matches' : 'No customer yet'"
            :text="q || segment ? 'Try another name or segment.' : 'A lead becomes a customer when they book.'"
        />
        <div v-else class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th class="right">Trips</th>
                        <th class="right">Lifetime value</th>
                        <th>Last trip</th>
                        <th>Segments</th>
                        <th>Next occasion</th>
                        <th>What we know</th>
                        <th v-if="maker" class="stay"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="c in customers.data" :key="c.id">
                        <td>
                            <div class="flex items-center gap-3">
                                <Avatar :name="c.name" :size="34" />
                                <div class="min-w-0">
                                    <Link :href="route('customers.show', c.id)" class="row-link font-semibold">{{ c.name }}</Link><span
                                        class="hint block truncate"
                                        >{{ c.phone ?? c.email }}</span
                                    >
                                </div>
                            </div>
                        </td>
                        <td class="right num">{{ c.trips_count }}</td>
                        <td class="right num font-semibold">{{ money(c.spent) }}</td>
                        <td>
                            <template v-if="c.next_trip_on"
                                ><span class="font-medium whitespace-nowrap">{{
                                    daysUntil(c.next_trip_on) > 0 ? `Leaves ${date(c.next_trip_on)}` : 'Travelling now'
                                }}</span></template
                            ><template v-else>{{ c.last_destination }}</template
                            ><span v-if="c.last_back_on" class="hint block whitespace-nowrap">{{
                                c.next_trip_on ? `before that: ${c.last_destination}` : ago(c.last_back_on)
                            }}</span>
                        </td>
                        <td>
                            <span class="flex max-w-52 flex-wrap gap-1"
                                ><span v-for="s in c.segments" :key="s.key" class="badge" :class="`tone-${s.tone}`">{{
                                    s.name
                                }}</span></span
                            >
                        </td>
                        <td>
                            <span
                                v-if="c.occasion"
                                class="badge whitespace-nowrap"
                                :class="c.occasion.days <= 7 ? 'tone-coral' : 'tone-gray'"
                                ><Icon :name="c.occasion.kind === 'Birthday' ? 'cake' : 'heart'" :size="12" />{{
                                    occasion(c.occasion)
                                }}</span
                            >
                        </td>
                        <td class="max-w-56 text-[12.5px] text-ink3">
                            <span class="line-clamp-2">{{ c.notes }}</span>
                        </td>
                        <td v-if="maker" class="stay">
                            <span class="flex justify-end gap-1.5"
                                ><button
                                    type="button"
                                    class="btn btn-ghost btn-icon btn-sm"
                                    :aria-label="`Send an offer to ${c.name}`"
                                    title="Send an offer"
                                    @click="offer(c)"
                                >
                                    <Icon name="gift" :size="15" /></button
                                ><Menu width="230px"
                                    ><Link :href="route('customers.show', c.id)" class="item"><Icon name="user" />Open the customer</Link
                                    ><Link
                                        v-if="can('inbox')"
                                        :href="route('customers.show', { customer: c.id, tab: 'messages' })"
                                        class="item"
                                        ><Icon name="inbox" />See the messages</Link
                                    ><button type="button" class="item" @click="pause(c)">
                                        <Icon :name="c.paused ? 'player-play' : 'player-pause'" />{{
                                            c.paused ? 'Allow offers again' : 'Stop all offers'
                                        }}
                                    </button></Menu
                                ></span
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pager :page="customers" word="customers" />
    </section>

    <CustomerForm v-model:open="adding" />
    <OfferBox v-model:open="offering" :customer="picked" />
</template>
