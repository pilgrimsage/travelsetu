<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Avatar from '@/components/ui/Avatar.vue';
import Bar from '@/components/ui/Bar.vue';
import Empty from '@/components/ui/Empty.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Pager from '@/components/ui/Pager.vue';
import PlanLock from '@/components/ui/PlanLock.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import Stat from '@/components/ui/Stat.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { allows, can, MAKE } from '@/lib/access';
import { date, fileSize, number, people, plural } from '@/lib/format';
import { setQuery, withQuery } from '@/lib/query';

const props = defineProps({
    show: String,
    group: String,
    q: String,
    amounts: Object,
    groups: Object,
    trips: Object,
    missing: Array,
    internal: Array,
});
const asking = ref(false);
const form = useForm({ trips: [] });
const openAsk = () => ((form.trips = props.missing.map((t) => t.id)), form.clearErrors(), (asking.value = true));
const send = () => form.post(route('documents.ask.many'), { preserveScroll: true, onSuccess: () => (asking.value = false) });
const cards = [
    ['building', 'Packs in progress', 'still collecting', 'files', 'amber'],
    ['ready', 'Ready to send', 'nothing is missing', 'circle-check', 'green'],
    ['blocked', 'Blocked', 'a check has failed', 'alert-triangle', 'red'],
    ['delivered', 'Delivered', 'the traveller has everything', 'send', 'purple'],
];
const color = { blocked: 'var(--coral)', ready: 'var(--g500)', delivered: 'var(--g500)' };
</script>

<template>
    <PageHead title="Documents" sub="Everything the traveller needs, in one pack. It cannot be sent while a check fails.">
        <SearchBox class="w-full sm:w-56" placeholder="Traveller or trip" :value="q" @search="(q) => setQuery({ q })" />
        <button v-if="can('documents', MAKE) && allows('documents') && missing.length" type="button" class="btn btn-cta" @click="openAsk">
            <Icon name="send" />Ask for missing papers
        </button>
    </PageHead>
    <PlanLock
        v-if="!allows('documents')"
        title="Collecting papers is not part of your plan"
        text="What you collected so far stays here to read. With a bigger plan, TravelSetu asks each traveller for what is missing and builds the pack."
    />
    <div class="mb-4 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
        <Stat
            v-for="[key, label, text, icon, tone] in cards"
            :key="key"
            :label="label"
            :value="number(amounts[key])"
            :text="text"
            :icon="icon"
            :tone="tone"
            :href="withQuery({ show: show === key ? null : key })"
            :active="show === key"
        />
    </div>
    <nav class="seg mb-4" aria-label="Kind of trip">
        <button type="button" :class="{ on: !group }" @click="setQuery({ group: null })">All</button
        ><button
            v-for="(count, name) in groups"
            :key="name"
            type="button"
            :class="{ on: group === name }"
            @click="setQuery({ group: name })"
        >
            {{ name }}<span class="num text-mut">{{ count }}</span>
        </button>
    </nav>

    <section v-if="!trips.data.length" class="card">
        <Empty
            icon="file-text"
            :title="q || show || group ? 'Nothing matches' : 'No trip yet'"
            text="A pack starts by itself when a booking is confirmed."
        />
    </section>
    <Link
        v-for="trip in trips.data"
        :key="trip.id"
        :href="route('documents.show', trip.id)"
        class="card card-flush mb-3 flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-3.5 hover:ring-1 hover:ring-g300"
    >
        <Avatar :name="trip.customer.name" />
        <span class="min-w-0 flex-1 basis-52"
            ><b class="block text-[14px] font-semibold">{{ trip.customer.name }}</b
            ><span class="hint"
                >{{ trip.title }}, {{ trip.status === 'completed' ? 'came back' : 'leaves' }}
                {{ date(trip.status === 'completed' ? trip.ends_on : trip.starts_on) }}, {{ people(trip.adults, trip.children) }}</span
            ></span
        >
        <span v-if="trip.group_type" class="badge tone-gray">{{ trip.group_type }}</span>
        <span class="w-32"
            ><Bar :value="trip.percent" :color="color[trip.state] ?? 'var(--amber)'" :label="`${trip.customer.name}'s pack`" /><span
                class="hint mt-1 block"
                >{{ trip.percent }}% ready</span
            ></span
        >
        <span v-if="trip.fixes" class="badge tone-red"><Icon name="alert-triangle" :size="12" />{{ trip.fixes }} to fix</span>
        <StatusBadge set="packState" :value="trip.state" />
    </Link>
    <Pager :page="trips" word="trips" />

    <section v-if="internal.length" class="card mt-5">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="h3">Internal only</h2>
            <span class="hint">Supplier rates and bank details. They cannot be added to any traveller's pack.</span>
        </header>
        <ul class="rows mt-1 text-[13px]">
            <li v-for="file in internal" :key="file.id">
                <span class="flex min-w-0 items-center gap-3"
                    ><Icon name="lock" :size="16" class="shrink-0 text-red" /><span class="min-w-0"
                        ><component
                            :is="can('bookings') ? 'a' : 'span'"
                            :href="file.url"
                            target="_blank"
                            class="block truncate font-medium"
                            >{{ file.name }}</component
                        ><span class="hint">{{
                            [file.vendor, file.customer, file.trip, fileSize(file.size)].filter(Boolean).join(', ')
                        }}</span></span
                    ></span
                ><span class="badge tone-red">{{ file.category === 'supplier' ? 'Supplier' : 'Internal' }}</span>
            </li>
        </ul>
    </section>

    <Modal
        v-model:open="asking"
        title="Ask for missing papers"
        sub="Each traveller gets their own list and a link to upload photos."
        width="560px"
    >
        <ul class="flex flex-col gap-2">
            <li v-for="trip in missing" :key="trip.id">
                <label class="flex items-center gap-3 rounded-xl border border-line px-3.5 py-2.5 text-[13px]"
                    ><input v-model="form.trips" type="checkbox" class="check" :value="trip.id" /><span class="min-w-0 flex-1"
                        ><b class="block font-medium">{{ trip.name }}</b
                        ><span class="hint">{{ trip.title }}, leaves {{ date(trip.starts_on) }}</span></span
                    ><span class="badge tone-amber">{{ plural(trip.owed, 'paper') }}</span></label
                >
            </li>
        </ul>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="asking = false">Cancel</button
            ><button type="button" class="btn btn-cta" :disabled="form.processing || !form.trips.length" @click="send">
                <Icon name="send" />Ask {{ plural(form.trips.length, 'traveller') }}
            </button></template
        >
    </Modal>
</template>
