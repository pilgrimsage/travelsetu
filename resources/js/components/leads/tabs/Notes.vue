<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import TaskForm from '@/components/tasks/TaskForm.vue';
import TaskList from '@/components/tasks/TaskList.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { can, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { ago, clock, shortDate } from '@/lib/format';

const props = defineProps({
    lead: { type: Object, required: true },
    data: { type: Object, required: true },
    options: { type: Object, required: true },
});
const mayChange = computed(() => can('leads', MAKE));
const plan = computed(() => props.data.plan);
const kinds = { do: ['Do', 'thumb-up', 'green'], no: ['Do not', 'circle-x', 'red'], prefer: ['They prefer', 'heart', 'purple'] };
const rule = reactive({ kind: 'do', text: '' });
const step = ref(null);
const note = useForm({ body: '', pinned: false });
const busy = reactive({ from: '', to: '' });
const task = reactive({ open: false, kind: 'task' });
const all = ref(false);
watch(plan, (p) => Object.assign(busy, { from: p.busy_from ?? '', to: p.busy_to ?? '' }), { immediate: true });
const notes = computed(() => (all.value ? props.data.notes : props.data.notes.slice(0, 3)));

const save = (data, then) =>
    router.put(route('leads.plan', props.lead.id), data, { preserveScroll: true, preserveState: true, onSuccess: then });
const addRule = () => rule.text.trim() && save({ rules: [...plan.value.rules, { ...rule }] }, () => (rule.text = ''));
const dropRule = (i) => save({ rules: plan.value.rules.filter((_, at) => at !== i) });
const saveBusy = () => save({ busy_from: busy.from || null, busy_to: busy.to || null });
function putStep(lane, changed) {
    save(
        {
            lanes: Object.fromEntries(
                Object.entries(plan.value.lanes).map(([key, steps]) => [
                    key,
                    steps.map((s) => (key === lane && s.id === changed.id ? { ...s, ...changed } : s)),
                ]),
            ),
        },
        () => (step.value = null),
    );
}
const edit = (lane, s) =>
    mayChange.value &&
    (step.value = {
        lane,
        note: '',
        date: '',
        time: '',
        user_id: props.lead.agent?.id ?? null,
        ...Object.fromEntries(Object.entries(s).filter(([, v]) => v !== null)),
    });
const closeStep = () =>
    putStep(step.value.lane, {
        ...step.value,
        lane: undefined,
        note: step.value.note || null,
        date: step.value.date || null,
        time: step.value.time || null,
    });
const stepIsBusy = computed(
    () => step.value?.time && plan.value.busy_from && step.value.time >= plan.value.busy_from && step.value.time < plan.value.busy_to,
);
async function reset() {
    if (
        await ask('Go back to your agency’s funnel?', {
            text: 'Ticks, dates and notes on this lead’s own plan are removed. The notes below stay.',
            action: 'Reset',
            danger: true,
        })
    )
        router.delete(route('leads.plan.reset', props.lead.id), { preserveScroll: true });
}
const addNote = () => note.post(route('leads.notes.store', props.lead.id), { preserveScroll: true, onSuccess: () => note.reset() });
const removeNote = (id) => router.delete(route('leads.notes.destroy', [props.lead.id, id]), { preserveScroll: true });
</script>

<template>
    <div class="flex flex-col gap-4">
        <section class="card">
            <h2 class="h3">Things to remember about {{ lead.name.split(' ')[0] }}</h2>
            <p class="hint mb-3">Everyone who opens this lead sees them, and so does AI.</p>
            <div class="flex flex-wrap gap-1.5">
                <span v-for="(r, i) in plan.rules" :key="i" class="badge !text-[12px]" :class="`tone-${kinds[r.kind][2]}`"
                    ><Icon :name="kinds[r.kind][1]" :size="13" /><b>{{ kinds[r.kind][0] }}:</b> {{ r.text
                    }}<button v-if="mayChange" type="button" :aria-label="`Remove ${r.text}`" @click="dropRule(i)">
                        <Icon name="x" :size="12" /></button></span
                ><span v-if="!plan.rules.length" class="hint"
                    >Nothing yet. For example: do offer a veg menu, do not call in the morning.</span
                >
            </div>
            <form v-if="mayChange" class="mt-3 flex flex-wrap items-center gap-2" @submit.prevent="addRule">
                <select v-model="rule.kind" class="input input-sm w-auto" aria-label="Kind">
                    <option v-for="(k, key) in kinds" :key="key" :value="key">{{ k[0] }}</option></select
                ><input
                    v-model="rule.text"
                    class="input input-sm min-w-[180px] flex-1"
                    placeholder="Write it in a few words"
                    maxlength="200"
                    aria-label="What to remember"
                /><button class="btn btn-soft btn-sm">Add</button>
            </form>
            <form
                v-if="mayChange"
                class="mt-3 flex flex-wrap items-center gap-2 border-t border-line pt-3 text-[13px]"
                @submit.prevent="saveBusy"
            >
                <Icon name="clock" :size="16" class="text-mut" />Do not call between<input
                    v-model="busy.from"
                    type="time"
                    class="input input-sm w-auto"
                    aria-label="From"
                />
                and <input v-model="busy.to" type="time" class="input input-sm w-auto" aria-label="To" /><button
                    class="btn btn-ghost btn-sm"
                >
                    Save
                </button>
            </form>
        </section>

        <section class="card">
            <header class="mb-3 flex flex-wrap items-center gap-2">
                <div class="mr-auto">
                    <h2 class="h3">Their way through the funnel</h2>
                    <p class="hint">Open a step to tick it, add a note, or give it a time and a person.</p>
                </div>
                <Link v-if="can('funnel')" :href="route('funnel')" class="btn btn-ghost btn-sm">Edit the funnel</Link
                ><button v-if="plan.is_own && mayChange" type="button" class="btn btn-plain btn-sm" @click="reset">Reset</button>
            </header>
            <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                <div
                    v-for="(steps, lane) in plan.lanes"
                    :key="lane"
                    class="rounded-2xl p-3"
                    :class="plan.active === lane ? 'bg-g50 ring-1 ring-g300' : 'bg-soft'"
                >
                    <p class="mb-2 flex items-center justify-between text-[12.5px] font-semibold">
                        {{ plan.names[lane] }}<span v-if="plan.active === lane" class="badge tone-green">Now</span>
                    </p>
                    <ol class="flex flex-col gap-1.5">
                        <li v-for="s in steps" :key="s.id">
                            <button
                                type="button"
                                class="flex w-full items-start gap-2 rounded-xl bg-card px-3 py-2 text-left shadow-sm hover:ring-1 hover:ring-g300"
                                @click="edit(lane, s)"
                            >
                                <Icon
                                    :name="s.done ? 'circle-check' : 'circle-dashed'"
                                    :size="17"
                                    class="mt-px"
                                    :class="s.done ? 'text-g500' : 'text-mut'"
                                /><span class="min-w-0 flex-1"
                                    ><span class="block text-[12.5px] font-medium" :class="s.done && 'text-ink3'">{{ s.title }}</span
                                    ><span v-if="s.date" class="hint block"
                                        >{{ shortDate(s.date) }}{{ s.time ? `, ${clock(s.time)}` : ''
                                        }}{{ s.user_id && plan.people[s.user_id] ? `, ${plan.people[s.user_id]}` : '' }}</span
                                    ><span v-if="s.note" class="hint line-clamp-2 block">{{ s.note }}</span></span
                                >
                            </button>
                        </li>
                    </ol>
                </div>
            </div>
        </section>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <section class="card">
                <h2 class="h3 mb-3">Notes</h2>
                <form v-if="mayChange" class="mb-3" @submit.prevent="addNote">
                    <textarea v-model="note.body" class="input" rows="3" placeholder="Write a note for the team" aria-label="Note" />
                    <p v-if="note.errors.body" class="error">{{ note.errors.body }}</p>
                    <div class="mt-2 flex items-center justify-between">
                        <label class="flex items-center gap-2 text-[12.5px]"
                            ><input v-model="note.pinned" type="checkbox" class="check" />Keep on top</label
                        ><button class="btn btn-solid btn-sm" :disabled="note.processing">Save note</button>
                    </div>
                </form>
                <Empty v-if="!data.notes.length" small icon="edit" title="No note yet" />
                <ul>
                    <li v-for="n in notes" :key="n.id" class="group flex gap-3 border-t border-line py-3 first:border-0">
                        <Avatar :name="n.by?.name ?? 'Team'" :size="28" />
                        <div class="min-w-0 flex-1">
                            <p class="text-[13.5px] whitespace-pre-line">{{ n.body }}</p>
                            <p class="hint">
                                <Icon v-if="n.pinned" name="star" :size="12" class="mr-1 inline text-amber" />{{ n.by?.name ?? 'Team' }},
                                {{ ago(n.at) }}
                            </p>
                        </div>
                        <button
                            v-if="mayChange"
                            type="button"
                            class="self-start p-1 text-mut opacity-0 group-hover:opacity-100 hover:text-red focus-visible:opacity-100"
                            aria-label="Remove the note"
                            @click="removeNote(n.id)"
                        >
                            <Icon name="trash" :size="15" />
                        </button>
                    </li>
                </ul>
                <button v-if="data.notes.length > 3" type="button" class="link text-[13px]" @click="all = !all">
                    {{ all ? 'Show fewer' : `See all ${data.notes.length}` }}
                </button>
            </section>
            <section class="card">
                <header class="mb-1 flex items-center justify-between gap-2">
                    <h2 class="h3 mr-auto">Tasks and reminders</h2>
                    <button type="button" class="btn btn-soft btn-sm" @click="Object.assign(task, { open: true, kind: 'task' })">
                        Task</button
                    ><button type="button" class="btn btn-soft btn-sm" @click="Object.assign(task, { open: true, kind: 'reminder' })">
                        Reminder
                    </button>
                </header>
                <Empty v-if="!data.tasks.length" small icon="checklist" title="No open task" /><TaskList v-else :tasks="data.tasks" />
            </section>
        </div>

        <TaskForm
            v-model:open="task.open"
            :kind="task.kind"
            :lead-id="lead.id"
            :team="options.team"
            :busy="plan.busy_from ? [plan.busy_from, plan.busy_to] : null"
        />
        <Modal :open="step !== null" :title="step?.title ?? ''" width="440px" @update:open="step = null">
            <form v-if="step" id="step-form" class="flex flex-col gap-4" @submit.prevent="closeStep">
                <label class="flex items-center gap-2.5 text-[13.5px] font-medium"
                    ><input v-model="step.done" type="checkbox" class="check" />This step is done</label
                >
                <Field v-slot="{ id }" label="Note" optional>
                    <textarea :id="id" v-model="step.note" class="input" rows="2" maxlength="500" />
                </Field>
                <template v-if="!step.done">
                    <div class="grid grid-cols-2 gap-3">
                        <Field v-slot="{ id }" label="Day" optional><input :id="id" v-model="step.date" type="date" class="input" /></Field
                        ><Field v-slot="{ id }" label="Time" optional
                            ><input :id="id" v-model="step.time" type="time" class="input"
                        /></Field>
                    </div>
                    <p v-if="stepIsBusy" class="-mt-2 rounded-xl bg-amber-bg px-3 py-2 text-[12.5px] text-amber">
                        They asked not to be called at this time.
                    </p>
                    <Field v-slot="{ id }" label="Who does it" hint="With a day and a time, this person gets a reminder."
                        ><select :id="id" v-model="step.user_id" class="input">
                            <option :value="null">Nobody yet</option>
                            <option v-for="p in options.team" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </select></Field
                    >
                </template>
            </form>
            <template #foot
                ><button type="button" class="btn btn-ghost" @click="step = null">Cancel</button
                ><button form="step-form" class="btn btn-cta">Save</button></template
            >
        </Modal>
    </div>
</template>
