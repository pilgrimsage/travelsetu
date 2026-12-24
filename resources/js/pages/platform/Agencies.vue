<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import Empty from '@/components/ui/Empty.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Pager from '@/components/ui/Pager.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import PlatformLayout from '@/layouts/PlatformLayout.vue';
import { ago, number, shortDate } from '@/lib/format';
import { states } from '@/lib/platform';

defineOptions({ layout: PlatformLayout });
const props = defineProps({
    filters: { type: Object, required: true },
    agencies: { type: Object, required: true },
    totals: { type: Object, required: true },
});
const all = computed(() => Object.values(props.totals).reduce((sum, count) => sum + Number(count), 0));
const go = (change) =>
    router.get(
        route('platform.agencies.index'),
        Object.fromEntries(Object.entries({ ...props.filters, ...change }).filter(([, value]) => value)),
        { preserveState: true, preserveScroll: true, replace: true },
    );
</script>

<template>
    <Head title="Agencies" />
    <PageHead title="Agencies" sub="Everyone who signed up." />
    <div class="mb-3 flex flex-wrap items-center gap-2">
        <div class="flex flex-1 flex-wrap gap-1.5" role="group" aria-label="State">
            <button
                type="button"
                class="chip"
                :class="{ on: !filters.status }"
                :aria-pressed="!filters.status"
                @click="go({ status: null })"
            >
                All <span class="text-mut">{{ number(all) }}</span></button
            ><button
                v-for="([label], key) in states"
                :key="key"
                type="button"
                class="chip"
                :class="{ on: filters.status === key }"
                :aria-pressed="filters.status === key"
                @click="go({ status: key })"
            >
                {{ label }} <span class="text-mut">{{ number(totals[key] ?? 0) }}</span>
            </button>
        </div>
        <SearchBox
            class="w-full sm:w-64"
            placeholder="Name or owner's email"
            :value="filters.search ?? ''"
            @search="(search) => go({ search })"
        />
    </div>
    <section class="card card-flush">
        <div v-if="agencies.data.length" class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Agency</th>
                        <th class="max-sm:hidden">State</th>
                        <th class="max-md:hidden">Plan</th>
                        <th class="right max-lg:hidden">Team</th>
                        <th class="right max-lg:hidden">Leads, 30 days</th>
                        <th class="right max-lg:hidden">Messages, 30 days</th>
                        <th class="right max-lg:hidden">Trips</th>
                        <th class="max-md:hidden">Last seen</th>
                        <th class="max-lg:hidden">Joined</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="agency in agencies.data"
                        :key="agency.id"
                        class="row-link"
                        @click="router.visit(route('platform.agencies.show', agency.id))"
                    >
                        <td>
                            <Link :href="route('platform.agencies.show', agency.id)" class="font-semibold hover:text-brand" @click.stop>{{
                                agency.name
                            }}</Link><span class="hint block">{{ [agency.owner?.email, agency.city].filter(Boolean).join(', ') }}</span
                            ><span class="mt-1 block sm:hidden"
                                ><Badge :tone="states[agency.status][1]">{{ states[agency.status][0] }}</Badge></span
                            >
                        </td>
                        <td class="max-sm:hidden">
                            <Badge :tone="states[agency.status][1]">{{ states[agency.status][0] }}</Badge><span
                                v-if="agency.status === 'trial'"
                                class="hint block"
                                >until {{ shortDate(agency.trial_ends_at) }}</span
                            >
                        </td>
                        <td class="max-md:hidden">{{ agency.plan }}</td>
                        <td class="right num max-lg:hidden">{{ number(agency.users) }}</td>
                        <td class="right num max-lg:hidden">{{ number(agency.leads) }}</td>
                        <td class="right num max-lg:hidden">{{ number(agency.messages) }}</td>
                        <td class="right num max-lg:hidden">{{ number(agency.trips) }}</td>
                        <td class="whitespace-nowrap max-md:hidden">{{ agency.seen_at ? ago(agency.seen_at) : 'Never' }}</td>
                        <td class="whitespace-nowrap max-lg:hidden">{{ shortDate(agency.created_at) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Empty v-else icon="building-store" title="No agency matches" text="Try another word or another state." />
        <Pager :page="agencies" word="agencies" />
    </section>
</template>
