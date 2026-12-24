<script setup>
import { Link } from '@inertiajs/vue3';
import Bar from '@/components/ui/Bar.vue';
import Empty from '@/components/ui/Empty.vue';
import { ago, date, daysUntil } from '@/lib/format';

defineProps({ lead: { type: Object, required: true }, data: { type: Object, required: true } });
</script>

<template>
    <section v-if="!data.trip" class="card">
        <Empty
            icon="file-text"
            title="Nothing to collect yet"
            text="Once the trip is booked, the list of passports, visas and permits it needs appears here."
        />
    </section>
    <div v-else class="grid items-start gap-4 lg:grid-cols-2">
        <section class="card">
            <header class="mb-3 flex items-center justify-between gap-2">
                <h2 class="h3">What we need from them</h2>
                <Link :href="route('documents.show', data.trip.id)" class="btn btn-ghost btn-sm">Open the papers</Link>
            </header>
            <p class="mb-1.5 flex justify-between text-[13px]">
                <span>{{ data.readiness.received }} of {{ data.readiness.total }} received</span><b>{{ data.readiness.percent }}% ready</b>
            </p>
            <Bar :value="data.readiness.percent" label="Pack ready" />
            <p v-if="daysUntil(data.due_on) > 0 && data.readiness.received < data.readiness.total" class="hint mt-2">
                Collection is due by {{ date(data.due_on) }}, 15 days before they travel ({{ ago(data.due_on) }}).
            </p>
            <ul class="rows mt-3">
                <li v-for="need in data.readiness.needs" :key="need.type">
                    <span class="flex items-center gap-2"
                        ><Icon
                            :name="need.done ? 'circle-check' : 'circle-dashed'"
                            :size="17"
                            :class="need.done ? 'text-g500' : 'text-amber'"
                        /><span
                            >{{ need.label }}<span v-if="!need.required" class="hint"> (optional)</span
                            ><span v-if="need.owing.length" class="hint block">Waiting for {{ need.owing.join(', ') }}</span></span
                        ></span
                    ><b class="num">{{ need.have }} of {{ need.total }}</b>
                </li>
            </ul>
        </section>
        <section class="card">
            <h2 class="h3 mb-2">What could stop this trip</h2>
            <Empty v-if="!data.readiness.checks.length" small icon="shield-check" title="No problem found" />
            <ul v-else class="flex flex-col gap-2">
                <li
                    v-for="(check, i) in data.readiness.checks"
                    :key="i"
                    class="rounded-xl px-3.5 py-2.5 text-[13px]"
                    :class="check.level === 'stop' ? 'bg-red-bg text-red' : 'bg-amber-bg text-amber'"
                >
                    <b>{{ check.title }}</b><br />{{ check.detail }}
                </li>
            </ul>
        </section>
    </div>
</template>
