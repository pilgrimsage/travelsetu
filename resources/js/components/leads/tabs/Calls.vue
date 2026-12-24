<script setup>
import { Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import LogCall from '@/components/calls/LogCall.vue';
import ScheduleCall from '@/components/calls/ScheduleCall.vue';
import Empty from '@/components/ui/Empty.vue';
import { can, MAKE } from '@/lib/access';
import { clock, dateTime, duration } from '@/lib/format';
import { callOutcome, callStage, temperature } from '@/lib/words';

defineProps({ lead: { type: Object, required: true }, data: { type: Object, required: true }, options: { type: Object, required: true } });
const planning = ref(false);
const logging = ref(false);
</script>

<template>
    <section class="card">
        <header class="mb-2 flex flex-wrap items-center gap-2">
            <h2 class="h3 mr-auto">Calls with {{ lead.name }}</h2>
            <template v-if="can('calls', MAKE)"
                ><button type="button" class="btn btn-ghost btn-sm" @click="logging = true">
                    <Icon name="edit" :size="14" />Write down a call</button
                ><button type="button" class="btn btn-cta btn-sm" @click="planning = true">
                    <Icon name="phone-call" :size="14" />Plan a call
                </button></template
            >
        </header>
        <p v-if="data.busy" class="mb-2 rounded-xl bg-amber-bg px-3.5 py-2 text-[12.5px] text-amber">
            Do not call between {{ clock(data.busy[0]) }} and {{ clock(data.busy[1]) }}.
        </p>
        <Empty
            v-if="!data.calls.length"
            icon="phone"
            title="No call yet"
            text="Plan one for AI or for someone in the team. Every call gets a summary and a next step."
        />
        <ul v-else class="flex flex-col gap-2.5">
            <li v-for="c in data.calls" :key="c.id">
                <Link
                    :href="route('calls.show', c.id)"
                    class="flex flex-wrap items-start gap-3 rounded-2xl border border-line p-4 hover:border-g400"
                >
                    <span class="flex size-10 items-center justify-center rounded-xl" :class="c.by === 'ai' ? 'tone-purple' : 'tone-blue'"
                        ><Icon :name="c.by === 'ai' ? 'sparkles' : 'headset'"
                    /></span>
                    <span class="min-w-[200px] flex-1"
                        ><span class="block font-semibold">{{ c.agent }}, {{ callStage[c.stage] ?? c.stage }}</span
                        ><span class="hint block">{{ dateTime(c.at) }}{{ c.seconds ? `, ${duration(c.seconds)}` : '' }}</span
                        ><span v-if="c.brief" class="mt-1 line-clamp-2 block text-[13px] text-ink2">{{ c.brief }}</span
                        ><span v-if="c.promise && !c.promise_kept_at" class="mt-1 block text-[12.5px] text-amber"
                            >We promised: {{ c.promise }}</span
                        ></span
                    >
                    <span class="flex gap-1.5"
                        ><span v-if="c.status === 'scheduled'" class="badge tone-amber">Planned</span
                        ><span v-else-if="c.status === 'cancelled'" class="badge tone-gray">Cancelled</span
                        ><span v-else class="badge" :class="`tone-${callOutcome[c.outcome]?.tone ?? 'gray'}`">{{
                            callOutcome[c.outcome]?.label ?? 'Done'
                        }}</span
                        ><span v-if="c.interest" class="badge" :class="`tone-${temperature[c.interest].tone}`">{{
                            temperature[c.interest].label
                        }}</span></span
                    >
                </Link>
            </li>
        </ul>
        <ScheduleCall v-model:open="planning" :lead="lead" :team="options.team" :aims="options.aims" :busy="data.busy" />
        <LogCall v-model:open="logging" :lead="lead" />
    </section>
</template>
