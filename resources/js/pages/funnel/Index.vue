<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DateRange from '@/components/ui/DateRange.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import { can, CHECK } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { number, plural } from '@/lib/format';
import { lanes as laneInfo, steps as stepInfo } from '@/lib/funnel';
import { useUnsaved } from '@/lib/unsaved';

const props = defineProps({ range: Object, lanes: Object, amounts: Object, isDefault: Boolean });
const checker = can('funnel', CHECK);
const count = (id) => props.amounts[id] ?? 0;
const share = (part, whole) => (count(whole) ? Math.round((count(part) / count(whole)) * 100) : 0);
const facts = computed(() => [
    [count('enquiry'), 'enquiries'],
    [count('itinerary'), 'got a plan with a price'],
    [count('advance'), `booked, ${share('advance', 'enquiry')}% of enquiries`],
    [count('nudge') + count('follow_up'), 'were reminded'],
    [count('referral'), 'came through a friend'],
]);

/* Looking at a step */
const seen = ref(null);

/* Changing the steps. Every change goes on a list, so it can be taken back. */
const editing = ref(false);
const past = ref([]);
const at = ref(0);
const draft = computed(() => (editing.value ? past.value[at.value] : props.lanes));
const copy = (value) => JSON.parse(JSON.stringify(value));
const isChanged = computed(() => editing.value && JSON.stringify(draft.value) !== JSON.stringify(props.lanes));
useUnsaved(() => isChanged.value);

function start() {
    past.value = [copy(props.lanes)];
    at.value = 0;
    editing.value = true;
}
function change(edit) {
    const next = copy(draft.value);
    edit(next);
    past.value = [...past.value.slice(0, at.value + 1), next].slice(-40);
    at.value = past.value.length - 1;
}
const rename = (lane, i, title) =>
    title.trim() && title.trim() !== draft.value[lane][i].title && change((lanes) => (lanes[lane][i].title = title.trim()));
const remove = (lane, i) => change((lanes) => lanes[lane].splice(i, 1));
const add = (lane) =>
    change((lanes) =>
        lanes[lane].push({ id: `step-${Math.random().toString(36).slice(2, 10)}`, title: 'New step', hint: null, icon: 'circle-dot' }),
    );
function move(from, to) {
    if (from.lane === to.lane && from.i === to.i) return;
    change((lanes) => {
        const [step] = lanes[from.lane].splice(from.i, 1);
        lanes[to.lane].splice(to.i, 0, step);
    });
}
const drag = ref(null);
const over = ref(null);
function drop(lane, i) {
    if (drag.value) move(drag.value, { lane, i });
    drag.value = over.value = null;
}
const errors = ref({});
const save = () =>
    router.put(
        route('funnel.update'),
        { lanes: draft.value },
        { preserveScroll: true, onSuccess: () => (editing.value = false), onError: (found) => (errors.value = found) },
    );
async function restore() {
    if (
        await ask('Put the first steps back?', {
            text: 'Your own steps and names go away. Ticks on leads stay.',
            action: 'Put them back',
            danger: true,
        })
    )
        router.put(route('funnel.update'), { lanes: null }, { preserveScroll: true, onSuccess: () => (editing.value = false) });
}
const order = ['win', 'yes', 'loop', 'no'];
</script>

<template>
    <PageHead title="Sales funnel" sub="The whole journey, from the ad a traveller sees to the offer that brings them back.">
        <template v-if="editing"
            ><button type="button" class="btn btn-ghost" @click="editing = false">Cancel</button
            ><button type="button" class="btn btn-cta" @click="save"><Icon name="check" />Save the funnel</button></template
        >
        <template v-else
            ><button v-if="checker" type="button" class="btn btn-ghost" @click="start"><Icon name="edit" />Change the steps</button
            ><Link v-if="can('calls')" :href="route('calls.index')" class="btn btn-cta"
                ><Icon name="phone-call" />Open Call Assist</Link
            ></template
        >
    </PageHead>

    <div v-if="editing" class="mb-4 flex flex-wrap items-center gap-2 rounded-2xl bg-amber-bg px-4 py-3 text-[13px] text-amber">
        <Icon name="edit" />
        <p class="mr-auto min-w-0 flex-1 basis-64">
            <b>You are changing the steps.</b> Drag a step or use its arrows. Click a name to change it.
        </p>
        <button type="button" class="btn btn-ghost btn-sm" :disabled="at === 0" @click="at--">
            <Icon name="arrow-back-up" :size="15" />Undo
        </button>
        <button type="button" class="btn btn-ghost btn-sm" :disabled="at >= past.length - 1" @click="at++">
            <Icon name="arrow-forward-up" :size="15" />Redo
        </button>
        <button v-if="!isDefault" type="button" class="btn btn-ghost btn-sm" @click="restore">
            <Icon name="refresh" :size="15" />First steps
        </button>
    </div>
    <template v-else>
        <DateRange class="mb-3" :range="range" :options="{ last_30: '30 days', last_90: '90 days', year: 'This year', all: 'All time' }" />
        <div class="mb-4 grid grid-cols-2 gap-2.5 md:grid-cols-5">
            <div v-for="[value, label] in facts" :key="label" class="card !py-3.5 max-md:last:col-span-2">
                <p class="num font-serif text-[26px] leading-none">{{ number(value) }}</p>
                <p class="hint mt-1">{{ label }}</p>
            </div>
        </div>
    </template>
    <p v-for="message in Object.values(errors)" :key="message" class="error mb-2">{{ message }}</p>

    <div class="grid items-start gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <section
            v-for="(lane, column) in order"
            :key="lane"
            class="card !p-3.5"
            :class="over?.lane === lane && 'ring-2 ring-g300'"
            @dragover.prevent="editing && (over = { lane })"
            @drop.prevent="drop(lane, draft[lane].length - (drag?.lane === lane ? 1 : 0))"
        >
            <h2 class="badge mb-3" :class="`tone-${laneInfo[lane].tone}`">
                <span class="num">{{ column + 1 }}</span>{{ laneInfo[lane].title }}
            </h2>
            <ol class="flex flex-col">
                <li v-for="(step, i) in draft[lane]" :key="step.id" class="funnel-step">
                    <div
                        v-if="editing"
                        class="rounded-2xl border border-dashed border-line p-2.5"
                        :class="[
                            laneInfo[lane].box,
                            drag?.lane === lane && drag.i === i && 'opacity-40',
                            over?.lane === lane && over.i === i && 'ring-2 ring-g500',
                        ]"
                        draggable="true"
                        @dragstart="((drag = { lane, i }), ($event.dataTransfer.effectAllowed = 'move'))"
                        @dragend="drag = over = null"
                        @dragover.prevent.stop="over = { lane, i }"
                        @drop.prevent.stop="drop(lane, i)"
                    >
                        <div class="flex items-center gap-2">
                            <Icon name="grip-vertical" :size="16" class="shrink-0 cursor-grab text-mut" /><input
                                :value="step.title"
                                class="input input-sm"
                                maxlength="60"
                                :aria-label="`Name of step ${i + 1}`"
                                @change="rename(lane, i, $event.target.value)"
                                @dragstart.stop.prevent
                            /><button
                                type="button"
                                class="btn btn-ghost btn-icon btn-sm"
                                :aria-label="`Remove ${step.title}`"
                                title="Remove"
                                @click="remove(lane, i)"
                            >
                                <Icon name="x" :size="14" />
                            </button>
                        </div>
                        <div class="mt-2 flex items-center gap-1.5 pl-6">
                            <button
                                type="button"
                                class="btn btn-ghost btn-icon btn-sm"
                                :disabled="i === 0"
                                :aria-label="`Move ${step.title} up`"
                                @click="move({ lane, i }, { lane, i: i - 1 })"
                            >
                                <Icon name="arrow-up" :size="14" /></button
                            ><button
                                type="button"
                                class="btn btn-ghost btn-icon btn-sm"
                                :disabled="i === draft[lane].length - 1"
                                :aria-label="`Move ${step.title} down`"
                                @click="move({ lane, i }, { lane, i: i + 1 })"
                            >
                                <Icon name="arrow-down" :size="14" /></button
                            ><select
                                class="input input-sm"
                                :value="lane"
                                :aria-label="`Part of the journey for ${step.title}`"
                                @change="move({ lane, i }, { lane: $event.target.value, i: draft[$event.target.value].length })"
                            >
                                <option v-for="key in order" :key="key" :value="key">{{ laneInfo[key].title }}</option>
                            </select>
                        </div>
                    </div>
                    <button
                        v-else
                        type="button"
                        class="flex w-full items-center gap-3 rounded-2xl p-2.5 text-left hover:shadow-sm"
                        :class="laneInfo[lane].box"
                        @click="seen = { ...step, lane }"
                    >
                        <span
                            class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-card"
                            :class="`text-${laneInfo[lane].tone === 'green' ? 'brand' : laneInfo[lane].tone}`"
                            ><Icon :name="step.icon" :size="17" /></span
                        ><span class="min-w-0 flex-1 text-[13px] font-semibold">{{ step.title }}</span
                        ><span class="num rounded-full bg-card px-2.5 py-0.5 text-[12.5px] font-semibold">{{
                            number(count(step.id))
                        }}</span>
                    </button>
                </li>
            </ol>
            <p v-if="!draft[lane].length" class="hint py-6 text-center">No steps. {{ editing ? 'Drop one here.' : '' }}</p>
            <button
                v-if="editing"
                type="button"
                class="btn btn-ghost btn-sm mt-3 w-full"
                :disabled="draft[lane].length >= 20"
                @click="add(lane)"
            >
                <Icon name="plus" :size="14" />Add a step
            </button>
            <div v-else-if="laneInfo[lane].gate" class="deep mt-4 flex items-center gap-3 !rounded-2xl !p-3">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/15"
                    ><Icon :name="laneInfo[lane].gate[0]" :size="17" /></span
                ><span class="text-[13px]"
                    ><b class="block font-semibold">{{ laneInfo[lane].gate[1] }}</b
                    ><span class="opacity-75">{{ laneInfo[lane].gate[2] }}</span></span
                >
            </div>
        </section>
    </div>
    <p v-if="!editing" class="hint mt-3 flex items-center gap-1.5">
        <Icon name="info-circle" :size="14" />The numbers are people who passed a step in this period. Steps you add yourself count the
        ticks on each lead.
    </p>

    <Modal
        :open="Boolean(seen)"
        :title="seen?.title ?? ''"
        :sub="seen ? laneInfo[seen.lane].title : ''"
        width="440px"
        @update:open="seen = null"
    >
        <template v-if="seen"
            ><p class="num font-serif text-[34px] leading-none">{{ number(count(seen.id)) }}</p>
            <p class="hint mt-1">
                {{ plural(count(seen.id), 'traveller').replace(/^\S+ /, '') }} passed this step{{
                    range.from ? `, ${range.label}` : ' so far'
                }}
            </p>
            <p class="mt-4 text-[13.5px] text-ink2">
                {{ stepInfo[seen.id]?.text ?? seen.hint ?? 'A step you added yourself. It counts when someone ticks it on a lead.' }}
            </p></template
        >
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="seen = null">Close</button
            ><Link v-if="stepInfo[seen?.id] && can(stepInfo[seen.id].page)" :href="route(stepInfo[seen.id].route)" class="btn btn-cta">{{
                stepInfo[seen.id].action
            }}</Link></template
        >
    </Modal>
</template>
