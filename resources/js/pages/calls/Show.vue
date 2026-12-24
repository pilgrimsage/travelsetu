<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref } from 'vue';
import LogCall from '@/components/calls/LogCall.vue';
import ScheduleCall from '@/components/calls/ScheduleCall.vue';
import TransferBox from '@/components/leads/TransferBox.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Empty from '@/components/ui/Empty.vue';
import { allows, can, MAKE } from '@/lib/access';
import { dateTime, duration, localInput } from '@/lib/format';
import { callOutcome, callStage, temperature } from '@/lib/words';

const props = defineProps({
    call: Object,
    person: Object,
    owner: Object,
    others: Array,
    team: Array,
    aims: Array,
    busy: Array,
    mayTransfer: Boolean,
});
const maker = can('calls', MAKE);
const box = reactive({ plan: false, log: false, transfer: false, next: false });
const isPlanned = computed(() => props.call.status === 'scheduled');
const lead = computed(() => props.call.lead && { ...props.call.lead, agent: props.owner });
const facts = computed(() =>
    [
        ['What they want', props.call.intent],
        ['Budget', props.call.budget_note],
        ['Mood', props.call.mood],
        ['What holds them back', props.call.objection],
        ['We now know', props.call.collected.join(', ')],
        ['Still missing', props.call.missing.join(', ')],
    ].filter(([, value]) => value),
);

const next = useForm({
    next_step: props.call.next_step ?? '',
    next_step_at: props.call.next_step_at ? localInput(props.call.next_step_at) : '',
});
const saveNext = () =>
    next
        .transform((data) => ({ next_step: data.next_step || null, next_step_at: data.next_step_at || null }))
        .patch(route('calls.update', props.call.id), { preserveScroll: true, onSuccess: () => (box.next = false) });
const keep = (kept) => router.patch(route('calls.update', props.call.id), { promise_kept: kept }, { preserveScroll: true });
const place = () => router.post(route('calls.place', props.call.id), {}, { preserveScroll: true });
const cancel = () => router.post(route('calls.cancel', props.call.id), {}, { preserveScroll: true });

/* The recording. Without one, the marks still take you to the right line of the transcript. */
const audio = ref(null);
const at = ref(0);
const playing = ref(false);
const speed = ref(1);
const length = computed(() => Math.max(1, props.call.seconds));
const lines = ref(null);
const text = ref('');
const shown = computed(() =>
    props.call.transcript
        .map((line, i) => ({ ...line, i }))
        .filter((line) => line.text.toLowerCase().includes(text.value.trim().toLowerCase())),
);
const now = computed(() => props.call.transcript.findLastIndex((line) => line.at !== undefined && line.at <= at.value));
const speakers = { ai: 'AI', agent: props.call.agent, customer: props.person.name.split(' ')[0] };
function toggle() {
    playing.value ? audio.value.pause() : audio.value.play();
}
function faster() {
    speed.value = { 1: 1.5, 1.5: 2, 2: 1 }[speed.value];
    if (audio.value) audio.value.playbackRate = speed.value;
}
async function jump(seconds) {
    at.value = seconds;
    text.value = '';
    if (audio.value) {
        audio.value.currentTime = seconds;
        audio.value.play();
    }
    await nextTick();
    const line = lines.value?.querySelector(`[data-line="${now.value}"]`);
    if (line) lines.value.scrollTo({ top: line.offsetTop - 12, behavior: 'smooth' });
}
const seek = (event) => jump(Math.round((event.offsetX / event.currentTarget.clientWidth) * length.value));
</script>

<template>
    <Link :href="route('calls.index')" class="hint mb-3 inline-flex items-center gap-1 hover:underline"
        ><Icon name="chevron-left" :size="14" />All calls</Link
    >
    <section class="card mb-4">
        <div class="flex flex-wrap items-start gap-4">
            <Avatar :name="person.name" :size="54" />
            <div class="min-w-0 flex-1 basis-60">
                <h1 class="text-[20px] font-semibold">{{ person.name }}</h1>
                <p class="mt-1 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[13px] text-ink3">
                    <a v-if="person.phone" :href="`tel:${person.phone}`" class="flex items-center gap-1 hover:underline"
                        ><Icon name="phone" :size="14" />{{ person.phone }}</a
                    ><span v-if="call.destination" class="flex items-center gap-1"
                        ><Icon name="map-pin" :size="14" />{{ call.destination }}</span
                    ><span v-if="isPlanned" class="badge tone-amber">Planned</span
                    ><span v-else-if="call.status === 'cancelled'" class="badge tone-gray">Cancelled</span
                    ><span v-else-if="call.outcome" class="badge" :class="`tone-${callOutcome[call.outcome].tone}`">{{
                        callOutcome[call.outcome].label
                    }}</span
                    ><span v-if="call.interest" class="badge" :class="`tone-${temperature[call.interest].tone}`">{{
                        temperature[call.interest].label
                    }}</span
                    ><span class="badge" :class="call.by === 'ai' ? 'tone-purple' : 'tone-blue'">{{
                        call.by === 'ai' ? 'AI call' : 'Personal call'
                    }}</span>
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Link v-if="lead && can('leads')" :href="route('leads.show', lead.id)" class="btn btn-ghost btn-sm"
                    ><Icon name="user" :size="15" />Lead</Link
                >
                <Link
                    v-if="person.customer_id && can('customers')"
                    :href="route('customers.show', person.customer_id)"
                    class="btn btn-ghost btn-sm"
                    ><Icon name="id" :size="15" />Customer</Link
                >
                <template v-if="maker && isPlanned"
                    ><button type="button" class="btn btn-ghost btn-sm" @click="cancel"><Icon name="x" :size="15" />Cancel it</button
                    ><button v-if="call.by === 'ai' && allows('calls.ai')" type="button" class="btn btn-cta btn-sm" @click="place">
                        <Icon name="phone-call" :size="15" />Call now</button
                    ><button v-else-if="lead" type="button" class="btn btn-cta btn-sm" @click="box.log = true">
                        <Icon name="edit" :size="15" />Write it down
                    </button></template
                >
                <template v-else
                    ><button v-if="maker && lead" type="button" class="btn btn-ghost btn-sm" @click="box.plan = true">
                        <Icon name="phone-call" :size="15" />Call again</button
                    ><button v-if="mayTransfer" type="button" class="btn btn-cta btn-sm" @click="box.transfer = true">
                        <Icon name="user-check" :size="15" />Hand over
                    </button></template
                >
            </div>
        </div>
        <dl class="mt-4 grid grid-cols-2 gap-x-5 gap-y-3 border-t border-line pt-4 md:grid-cols-5">
            <div>
                <dt class="eyebrow">When</dt>
                <dd class="mt-0.5 text-[14px] font-semibold">{{ dateTime(call.at) }}</dd>
                <dd class="hint">{{ callStage[call.stage] }}</dd>
            </div>
            <div>
                <dt class="eyebrow">How long</dt>
                <dd class="num mt-0.5 text-[14px] font-semibold">{{ duration(call.seconds) }}</dd>
                <dd class="hint">{{ call.agent }}</dd>
            </div>
            <div>
                <dt class="eyebrow">Understood</dt>
                <dd class="num mt-0.5 text-[14px] font-semibold">{{ call.accuracy ? `${call.accuracy}%` : 'Not measured' }}</dd>
                <dd class="hint">how clearly AI heard it</dd>
            </div>
            <div>
                <dt class="eyebrow">Looked after by</dt>
                <dd class="mt-0.5 text-[14px] font-semibold">{{ owner?.name ?? 'Nobody yet' }}</dd>
                <dd class="hint">{{ owner?.role }}</dd>
            </div>
            <div>
                <dt class="eyebrow">Next step</dt>
                <dd class="mt-0.5 text-[14px] font-semibold">{{ call.next_step ?? 'None yet' }}</dd>
                <dd v-if="call.next_step_at" class="hint">{{ dateTime(call.next_step_at) }}</dd>
            </div>
        </dl>
    </section>

    <section v-if="call.transcript.length || call.recording" class="card mb-4 flex flex-wrap items-center gap-4">
        <audio
            v-if="call.recording"
            ref="audio"
            :src="call.recording"
            preload="metadata"
            @timeupdate="at = $event.target.currentTime"
            @play="playing = true"
            @pause="playing = false"
        />
        <button
            type="button"
            class="btn btn-solid btn-icon !size-11"
            :disabled="!call.recording"
            :aria-label="playing ? 'Pause' : 'Play'"
            @click="toggle"
        >
            <Icon :name="playing ? 'player-pause' : 'player-play'" />
        </button>
        <div class="min-w-0 flex-1 basis-60">
            <div class="relative h-8 cursor-pointer" role="presentation" @click="seek">
                <span class="absolute inset-x-0 top-3.5 h-1.5 rounded-full bg-soft" /><span
                    class="absolute top-3.5 left-0 h-1.5 rounded-full bg-g500"
                    :style="{ width: `${Math.min(100, (at / length) * 100)}%` }"
                /><button
                    v-for="h in call.highlights"
                    :key="h.at"
                    type="button"
                    class="absolute top-1.5 h-5 w-1.5 -translate-x-1/2 rounded-full bg-amber ring-2 ring-card"
                    :style="{ left: `${(h.at / length) * 100}%` }"
                    :title="h.text"
                    :aria-label="`${duration(h.at)}: ${h.text}`"
                    @click.stop="jump(h.at)"
                />
            </div>
            <p class="hint flex justify-between">
                <span class="num">{{ duration(at) }} / {{ duration(call.seconds) }}</span
                ><span v-if="!call.recording">No recording attached. The marks jump in the transcript.</span>
            </p>
        </div>
        <button type="button" class="btn btn-ghost btn-sm num" :disabled="!call.recording" aria-label="Speed" @click="faster">
            {{ speed }}x
        </button>
        <a v-if="call.recording" :href="call.recording" download class="btn btn-ghost btn-icon btn-sm" aria-label="Download the recording"
            ><Icon name="download" :size="15"
        /></a>
    </section>

    <div class="grid items-start gap-4 lg:grid-cols-2 xl:grid-cols-3">
        <div class="flex min-w-0 flex-col gap-4">
            <section class="card">
                <h2 class="h3 mb-2">{{ isPlanned ? 'What the call is for' : 'Summary' }}</h2>
                <p class="text-[13.5px] text-ink2">{{ call.brief ?? (isPlanned ? call.next_step : 'Nothing was written down.') }}</p>
                <dl v-if="facts.length" class="mt-3 flex flex-col gap-2 border-t border-line pt-3 text-[13px]">
                    <div v-for="[label, value] in facts" :key="label" class="flex justify-between gap-4">
                        <dt class="shrink-0 text-ink3">{{ label }}</dt>
                        <dd class="text-right font-medium">{{ value }}</dd>
                    </div>
                </dl>
                <p v-if="call.consent_given === false" class="panel mt-3 text-[13px]">
                    <Icon name="lock" :size="15" class="mr-1.5 inline" />They said no to the recording, so only the outcome is kept.
                </p>
                <div
                    v-if="call.promise"
                    class="mt-3 flex items-start gap-2.5 rounded-2xl p-3 text-[13px]"
                    :class="call.promise_kept_at ? 'bg-g50 text-brand' : 'bg-amber-bg text-amber'"
                >
                    <Icon :name="call.promise_kept_at ? 'circle-check' : 'bell-ringing'" class="mt-0.5 shrink-0" />
                    <p class="flex-1">
                        <b class="block">{{ call.promise_kept_at ? 'Promise kept' : 'We promised' }}</b>{{ call.promise }}
                    </p>
                    <button v-if="maker" type="button" class="btn btn-ghost btn-sm" @click="keep(!call.promise_kept_at)">
                        {{ call.promise_kept_at ? 'Not yet' : 'Done' }}
                    </button>
                </div>
            </section>
            <section v-if="!isPlanned" class="card">
                <header class="mb-2 flex items-center justify-between">
                    <h2 class="h3">What to do next</h2>
                    <button v-if="maker && !box.next" type="button" class="link text-[13px]" @click="box.next = true">Change</button>
                </header>
                <form v-if="box.next" class="flex flex-col gap-2.5" @submit.prevent="saveNext">
                    <input v-model="next.next_step" class="input" maxlength="200" aria-label="Next step" placeholder="Next step" /><input
                        v-model="next.next_step_at"
                        type="datetime-local"
                        class="input"
                        aria-label="By when"
                    />
                    <div class="flex gap-2">
                        <button class="btn btn-solid btn-sm" :disabled="next.processing">Save</button
                        ><button type="button" class="btn btn-ghost btn-sm" @click="box.next = false">Cancel</button>
                    </div>
                </form>
                <p v-else class="text-[13.5px]">
                    <b class="font-semibold">{{ call.next_step ?? 'Nothing planned. A lead without a next step goes cold.' }}</b><span
                        v-if="call.next_step_at"
                        class="hint block"
                        >{{ dateTime(call.next_step_at) }}</span
                    >
                </p>
                <div v-if="lead" class="mt-3 flex flex-wrap gap-2">
                    <Link v-if="can('inbox')" :href="route('leads.show', { lead: lead.id, tab: 'inbox' })" class="btn btn-ghost btn-sm"
                        ><Icon name="message" :size="14" />Write to them</Link
                    ><button v-if="maker" type="button" class="btn btn-ghost btn-sm" @click="box.plan = true">
                        <Icon name="calendar-plus" :size="14" />Plan a call
                    </button>
                </div>
            </section>
            <section v-if="others.length" class="card">
                <h2 class="h3 mb-1">Other calls</h2>
                <ul class="rows text-[13px]">
                    <li v-for="c in others" :key="c.id">
                        <Link :href="route('calls.show', c.id)" class="flex w-full items-center justify-between gap-3 hover:underline"
                            ><span>{{ dateTime(c.at) }}</span
                            ><span class="hint">{{
                                c.status === 'scheduled' ? 'Planned' : (callOutcome[c.outcome]?.label ?? 'Cancelled')
                            }}</span></Link
                        >
                    </li>
                </ul>
            </section>
        </div>
        <section class="card min-w-0" :class="!call.highlights.length && 'xl:col-span-2'">
            <header class="mb-3 flex flex-wrap items-center gap-2">
                <h2 class="h3 mr-auto">What was said</h2>
                <input
                    v-if="call.transcript.length > 4"
                    v-model="text"
                    type="search"
                    class="input input-sm !w-40"
                    placeholder="Search the call"
                    aria-label="Search the call"
                />
            </header>
            <Empty
                v-if="!call.transcript.length"
                small
                icon="message-off"
                title="No transcript"
                :text="
                    isPlanned
                        ? 'It appears here after the call.'
                        : call.by === 'human'
                          ? 'Personal calls keep the summary only.'
                          : 'There is nothing to read for this call.'
                "
            />
            <ol v-else ref="lines" class="scroll-thin relative flex max-h-[460px] flex-col gap-2 overflow-y-auto pr-1">
                <li
                    v-for="line in shown"
                    :key="line.i"
                    :data-line="line.i"
                    class="max-w-[88%] rounded-2xl px-3.5 py-2.5 text-[13px]"
                    :class="[
                        line.who === 'customer' ? 'self-start rounded-bl-md bg-soft' : 'self-end rounded-br-md bg-g100',
                        line.i === now && at > 0 && 'ring-2 ring-g400',
                    ]"
                >
                    <b class="eyebrow flex gap-2"
                        >{{ speakers[line.who]
                        }}<button
                            v-if="line.at !== undefined"
                            type="button"
                            class="num font-medium opacity-60 hover:underline"
                            @click="jump(line.at)"
                        >
                            {{ duration(line.at) }}
                        </button></b
                    >{{ line.text }}
                </li>
                <li v-if="!shown.length" class="hint py-4 text-center">Nobody said that.</li>
            </ol>
        </section>
        <section v-if="call.highlights.length" class="card min-w-0">
            <h2 class="h3 mb-1">Moments that matter</h2>
            <ul class="rows">
                <li v-for="h in call.highlights" :key="h.at" class="!p-0">
                    <button type="button" class="flex w-full items-center gap-3 py-2.5 text-left text-[13px]" @click="jump(h.at)">
                        <span class="badge tone-green num">{{ duration(h.at) }}</span><span class="flex-1">{{ h.text }}</span
                        ><Icon name="chevron-right" :size="14" class="text-mut" />
                    </button>
                </li>
            </ul>
        </section>
    </div>
    <template v-if="lead"
        ><ScheduleCall v-model:open="box.plan" :lead="lead" :team="team" :aims="aims" :busy="busy" /><LogCall
            v-model:open="box.log"
            :lead="lead"
            :call="isPlanned ? call : null" /><TransferBox v-model:open="box.transfer" :lead="lead" :team="team"
    /></template>
</template>
