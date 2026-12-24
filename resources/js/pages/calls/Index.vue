<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import LogCall from '@/components/calls/LogCall.vue';
import ScheduleCall from '@/components/calls/ScheduleCall.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Empty from '@/components/ui/Empty.vue';
import LeadPicker from '@/components/ui/LeadPicker.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Pager from '@/components/ui/Pager.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import { allows, can, CHECK, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { dateTime, duration, plural } from '@/lib/format';
import { setQuery } from '@/lib/query';
import { callOutcome, callStage, temperature } from '@/lib/words';

const props = defineProps({
    filters: Object,
    stages: Object,
    amounts: Array,
    promises: Number,
    calls: Object,
    planned: Array,
    queue: Object,
    rules: Object,
    team: Array,
    aims: Array,
});
const maker = can('calls', MAKE);
const total = (test) => props.amounts.filter(test).reduce((sum, row) => sum + row.total, 0);
const dots = {
    nudge: 'dot-amber',
    follow_up: 'dot-coral',
    ai_call: 'dot-purple',
    human: 'dot-blue',
    after_booking: 'dot-green',
    remarketing: 'dot-purple',
    requested: 'dot-green',
};
const stages = computed(() => [
    { key: null, label: 'Every stage', total: total(() => true), dot: 'dot-gray' },
    ...Object.keys(props.stages).map((key) => ({ key, label: callStage[key], total: total((r) => r.stage === key), dot: dots[key] })),
]);
const callers = computed(() => [
    { key: null, label: 'Everyone', total: total(() => true), dot: 'dot-gray' },
    { key: 'ai', label: 'AI', total: total((r) => r.by === 'ai'), dot: 'dot-purple' },
    { key: 'human', label: 'Your team', total: total((r) => r.by === 'human'), dot: 'dot-blue' },
]);

const box = reactive({ consent: false, queue: false, pick: null, plan: false, log: false });
const lead = ref(null);
const call = ref(null);
function picked(person) {
    lead.value = person;
    call.value = null;
    box[box.pick] = true;
    box.pick = null;
}
function write(item) {
    lead.value = item.lead;
    call.value = item;
    box.log = true;
}
const place = (item) => router.post(route('calls.place', item.id), {}, { preserveScroll: true });
async function cancel(item) {
    if (await ask(`Cancel the call to ${item.name}?`, { action: 'Cancel the call', danger: true }))
        router.post(route('calls.cancel', item.id), {}, { preserveScroll: true });
}
const run = () => router.post(route('calls.queue'), {}, { preserveScroll: true, onSuccess: () => (box.queue = false) });
const isLate = (item) => new Date(item.scheduled_for) < new Date();
</script>

<template>
    <PageHead
        title="AI Call Assist"
        sub="Every call the AI made and every call your team made, summed up, so nobody has to sit through a recording."
    >
        <button type="button" class="btn btn-ghost" @click="box.consent = true"><Icon name="lock" />Recording consent</button>
        <Menu v-if="maker" width="210px" label="Add a call"
            ><template #trigger="{ toggle, open }"
                ><button type="button" class="btn btn-ghost" :aria-expanded="open" @click.stop="toggle">
                    <Icon name="plus" />Add a call
                </button></template
            ><button type="button" class="item" @click="box.pick = 'plan'"><Icon name="calendar-plus" />Plan a call</button
            ><button type="button" class="item" @click="box.pick = 'log'"><Icon name="edit" />Write down a call</button></Menu
        >
        <button v-if="can('calls', CHECK) && allows('calls.ai')" type="button" class="btn btn-cta" @click="box.queue = true">
            <Icon name="phone-call" />Run the call queue<span
                v-if="queue.waiting"
                class="num rounded-full bg-white/25 px-1.5 text-[11px]"
                >{{ queue.waiting }}</span
            >
        </button>
    </PageHead>

    <div class="grid items-start gap-4 lg:grid-cols-[210px_minmax(0,1fr)]">
        <nav class="card !p-3 max-lg:hidden" aria-label="Filter calls">
            <template v-for="(list, name) in { stage: stages, by: callers }" :key="name">
                <h2 class="eyebrow px-2 pt-2 pb-1.5">{{ name === 'stage' ? 'Stage' : 'Who called' }}</h2>
                <button
                    v-for="item in list"
                    :key="item.key ?? 'all'"
                    type="button"
                    class="flex w-full items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-[13px]"
                    :class="(filters[name] ?? null) === item.key ? 'bg-g50 font-semibold text-brand' : 'hover:bg-soft'"
                    @click="setQuery({ [name]: item.key })"
                >
                    <i class="size-2 shrink-0 rounded-full" :class="item.dot" />{{ item.label
                    }}<span class="num ml-auto text-[12px] text-mut">{{ item.total }}</span>
                </button>
            </template>
        </nav>
        <div class="min-w-0">
            <section v-if="planned.length" class="card card-flush mb-4">
                <header class="flex items-center gap-2 px-5 pt-4 pb-1">
                    <h2 class="h3">Planned</h2>
                    <span class="badge tone-gray">{{ planned.length }}</span>
                </header>
                <ul class="rows px-5 pb-2">
                    <li v-for="c in planned" :key="c.id" class="flex-wrap">
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-xl"
                            :class="c.by === 'ai' ? 'tone-purple' : 'tone-blue'"
                            ><Icon :name="c.by === 'ai' ? 'sparkles' : 'headset'" :size="17"
                        /></span>
                        <div class="min-w-0 flex-1 basis-40">
                            <Link :href="route('calls.show', c.id)" class="font-semibold hover:underline">{{ c.name }}</Link>
                            <p class="hint truncate">{{ [c.next_step, c.agent].filter(Boolean).join(', ') }}</p>
                        </div>
                        <span class="hint whitespace-nowrap" :class="isLate(c) && '!text-red'">{{ dateTime(c.scheduled_for) }}</span>
                        <span v-if="maker" class="flex gap-1.5"
                            ><button
                                v-if="c.by === 'ai' && allows('calls.ai')"
                                type="button"
                                class="btn btn-ghost btn-sm"
                                @click="place(c)"
                            >
                                <Icon name="phone-call" :size="14" />Call now</button
                            ><button v-else-if="c.lead" type="button" class="btn btn-ghost btn-sm" @click="write(c)">
                                <Icon name="edit" :size="14" />Write it down</button
                            ><button
                                type="button"
                                class="btn btn-ghost btn-icon btn-sm"
                                :aria-label="`Cancel the call to ${c.name}`"
                                title="Cancel"
                                @click="cancel(c)"
                            >
                                <Icon name="x" :size="14" /></button
                        ></span>
                    </li>
                </ul>
            </section>

            <div class="mb-3 flex flex-wrap items-center gap-2">
                <SearchBox class="w-full sm:w-60" placeholder="Name, place or number" :value="filters.q" @search="(q) => setQuery({ q })" />
                <select
                    class="input input-sm !w-auto lg:hidden"
                    aria-label="Stage"
                    :value="filters.stage ?? ''"
                    @change="setQuery({ stage: $event.target.value || null })"
                >
                    <option v-for="s in stages" :key="s.key ?? 'all'" :value="s.key ?? ''">{{ s.label }}</option>
                </select>
                <select
                    class="input input-sm !w-auto lg:hidden"
                    aria-label="Who called"
                    :value="filters.by ?? ''"
                    @change="setQuery({ by: $event.target.value || null })"
                >
                    <option v-for="s in callers" :key="s.key ?? 'all'" :value="s.key ?? ''">{{ s.label }}</option>
                </select>
                <select
                    class="input input-sm !w-auto"
                    aria-label="How it went"
                    :value="filters.outcome ?? ''"
                    @change="setQuery({ outcome: $event.target.value || null })"
                >
                    <option value="">Every outcome</option>
                    <option v-for="(o, key) in callOutcome" :key="key" :value="key">{{ o.label }}</option>
                </select>
                <select
                    class="input input-sm !w-auto"
                    aria-label="Interest"
                    :value="filters.interest ?? ''"
                    @change="setQuery({ interest: $event.target.value || null })"
                >
                    <option value="">Any interest</option>
                    <option v-for="(t, key) in temperature" :key="key" :value="key">{{ t.label }}</option>
                </select>
                <button
                    type="button"
                    class="chip"
                    :class="{ on: filters.next === 'none' }"
                    @click="setQuery({ next: filters.next === 'none' ? null : 'none' })"
                >
                    No next step
                </button>
                <button
                    type="button"
                    class="chip"
                    :class="{ on: filters.next === 'promise' }"
                    @click="setQuery({ next: filters.next === 'promise' ? null : 'promise' })"
                >
                    Promise still open<span class="num opacity-60">{{ promises }}</span>
                </button>
            </div>
            <section v-if="!calls.data.length" class="card">
                <Empty icon="phone" title="No calls here" text="Take a filter away, or plan the first call from a lead." />
            </section>
            <ul class="flex flex-col gap-2.5">
                <li v-for="c in calls.data" :key="c.id">
                    <Link
                        :href="route('calls.show', c.id)"
                        class="card flex flex-wrap items-center gap-x-4 gap-y-2 border-l-[3px] hover:shadow-md"
                        :class="c.interest ? `edge-${temperature[c.interest].tone}` : 'border-l-line'"
                    >
                        <Avatar :name="c.name" :size="40" />
                        <span class="min-w-0 flex-1 basis-52">
                            <span class="flex flex-wrap items-center gap-1.5"
                                ><b class="text-[14px] font-semibold">{{ c.name }}</b
                                ><span class="badge" :class="`tone-${callOutcome[c.outcome]?.tone ?? 'gray'}`">{{
                                    callOutcome[c.outcome]?.label ?? 'Done'
                                }}</span
                                ><span class="badge" :class="c.by === 'ai' ? 'tone-purple' : 'tone-blue'">{{
                                    c.by === 'ai' ? 'AI' : 'Person'
                                }}</span></span
                            >
                            <span class="hint mt-1 flex flex-wrap gap-x-3 gap-y-0.5"
                                ><span class="flex items-center gap-1"
                                    ><i class="size-1.5 rounded-full" :class="dots[c.stage]" />{{ callStage[c.stage] }}</span
                                ><span v-if="c.destination" class="flex items-center gap-1"
                                    ><Icon name="map-pin" :size="12" />{{ c.destination }}</span
                                ><span class="flex items-center gap-1"><Icon name="clock" :size="12" />{{ duration(c.seconds) }}</span
                                ><span v-if="c.by === 'human'" class="flex items-center gap-1"
                                    ><Icon name="user" :size="12" />{{ c.agent }}</span
                                ></span
                            >
                        </span>
                        <span
                            class="flex max-w-full flex-col items-end gap-0.5 text-right max-sm:w-full max-sm:flex-row max-sm:flex-wrap max-sm:items-center max-sm:gap-2 max-sm:text-left"
                        >
                            <span class="flex items-center gap-2"
                                ><span v-if="c.interest" class="badge" :class="`tone-${temperature[c.interest].tone}`">{{
                                    temperature[c.interest].label
                                }}</span
                                ><span class="hint whitespace-nowrap">{{ dateTime(c.at) }}</span></span
                            >
                            <span class="text-[12.5px]" :class="c.next_step ? 'text-brand' : 'text-coral'">{{
                                c.next_step ?? 'No next step yet'
                            }}</span>
                            <span v-if="c.promise && !c.promise_kept_at" class="flex items-center gap-1 text-[12px] text-amber"
                                ><Icon name="bell-ringing" :size="12" />{{ c.promise }}</span
                            >
                        </span>
                    </Link>
                </li>
            </ul>
            <div class="mt-3"><Pager :page="calls" word="calls" /></div>
        </div>
    </div>

    <Modal v-model:open="box.consent" title="Recording consent" sub="How every AI call begins, in the first 15 seconds." width="480px">
        <blockquote class="rounded-2xl bg-g50 p-4 text-[14px] text-brand">“{{ rules.consent_line }}”</blockquote>
        <ul class="rows mt-3 text-[13px]">
            <li><span class="text-ink3">If they say no</span><b class="text-right font-medium">Only the outcome is kept</b></li>
            <li>
                <span class="text-ink3">Languages</span><b class="text-right font-medium">{{ rules.languages.join(', ') }}</b>
            </li>
            <li>
                <span class="text-ink3">Recordings and transcripts</span
                ><b class="text-right font-medium">Deleted after {{ plural(Number(rules.keep_days), 'day') }}</b>
            </li>
        </ul>
        <p class="hint mt-3">
            India’s Digital Personal Data Protection Act, 2023 asks for a clear yes before personal data is recorded. The summary and the
            next step stay on the lead.
        </p>
        <template #foot
            ><Link v-if="can('settings', CHECK)" :href="route('settings.show', 'other')" class="btn btn-ghost">Change this</Link
            ><button type="button" class="btn btn-solid" @click="box.consent = false">Good</button></template
        >
    </Modal>
    <Modal v-model:open="box.queue" title="Run the call queue" sub="AI calls everyone whose reminders got no answer." width="480px">
        <ul class="rows text-[13px]">
            <li>
                <span class="text-ink3">Waiting for a call</span><b class="num font-medium">{{ plural(queue.waiting, 'lead') }}</b>
            </li>
            <li>
                <span class="text-ink3">Calling hours</span><b class="font-medium">{{ queue.from }} AM to {{ queue.to - 12 }} PM</b>
            </li>
            <li>
                <span class="text-ink3">Voice</span
                ><b class="font-medium">{{
                    !queue.voice || queue.voice.vendor === 'sandbox' ? 'Try-out, nobody is really phoned' : queue.voice.vendor
                }}</b>
            </li>
        </ul>
        <p class="panel mt-3 text-[13px] text-ink2">
            The calls are planned ten minutes apart. Nobody hears from AI twice in a day, and people whose automation you switched off are
            left out.
        </p>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="box.queue = false">Cancel</button
            ><button type="button" class="btn btn-cta" :disabled="!queue.waiting" @click="run">
                <Icon name="phone-call" />Plan {{ plural(Math.min(queue.waiting, 50), 'call') }}
            </button></template
        >
    </Modal>
    <Modal :open="Boolean(box.pick)" title="Who is the call with?" width="460px" @update:open="box.pick = null"
        ><LeadPicker v-if="box.pick" :open="box.pick === 'plan'" @pick="picked"
    /></Modal>
    <template v-if="lead"
        ><ScheduleCall v-model:open="box.plan" :lead="lead" :team="team" :aims="aims" /><LogCall
            v-model:open="box.log"
            :lead="lead"
            :call="call"
    /></template>
</template>
