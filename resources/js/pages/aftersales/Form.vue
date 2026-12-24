<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import PageHead from '@/components/ui/PageHead.vue';
import { allows, can, CHECK, MAKE } from '@/lib/access';
import { approvals, whenText } from '@/lib/aftersales';
import { ask } from '@/lib/confirm';
import { ago, plural } from '@/lib/format';
import { postJson } from '@/lib/http';
import { notice } from '@/lib/notice';
import { useUnsaved } from '@/lib/unsaved';
import { channels as names } from '@/lib/words';

const props = defineProps({ type: String, segment: String, rule: Object, segments: Array, channels: Array, maxPerMonth: Number });
const isAuto = props.type === 'auto';
const from = (rule) => ({
    type: props.type,
    name: rule?.name ?? '',
    segment: rule ? rule.segment : props.segment,
    channel: rule?.channel ?? props.channels.find((c) => c.ready)?.key ?? 'whatsapp',
    message: rule?.message ?? '',
    trigger: { kind: isAuto ? 'after_trip' : 'date', days: 2, months: 12, occasion: null, date: '', time: '10:00', ...rule?.trigger },
});
const form = useForm(from(props.rule));
const editing = ref(!props.rule);
const saved = ref(false);
const may = can('aftersales', MAKE) && allows('aftersales');
const starts = can('aftersales', CHECK) && allows('aftersales');
useUnsaved(() => editing.value && form.isDirty && !saved.value);

const kinds = { after_trip: 'Days after they get home', on_day: 'On their special day', quiet: 'When they go quiet' };
const group = computed(() => props.segments.find((s) => s.key === form.segment));
const fits = ref({ group: 0, today: 0, names: [], example: null });
let timer = null;
async function look() {
    try {
        fits.value = await postJson(route('aftersales.audience'), { type: props.type, segment: form.segment, trigger: clean() });
    } catch {
        // The form says what is wrong when it is saved.
    }
}
watch(
    () => [form.segment, form.trigger.kind, form.trigger.days, form.trigger.months, form.trigger.occasion],
    () => (clearTimeout(timer), (timer = setTimeout(look, 300))),
);
onMounted(() => may && look());

/** Only what the chosen kind needs. */
function clean() {
    const { kind, days, months, occasion, date, time } = form.trigger;

    return { kind, ...{ after_trip: { days }, quiet: { months }, on_day: { occasion }, date: { date: date || null, time } }[kind] };
}
const example = computed(() => {
    const person = fits.value.example ?? { name: 'Asha', last_destination: 'Bhutan' };

    return (form.message || 'Your message shows up here.')
        .replaceAll('{name}', person.name.split(' ')[0])
        .replaceAll('{dest}', person.last_destination ?? 'Bhutan')
        .replaceAll('{occasion}', form.trigger.occasion ?? 'birthday');
});
function save(start) {
    const options = {
        preserveScroll: true,
        onSuccess: () => ((editing.value = false), form.defaults(form.data())),
        onError: () => (saved.value = false),
    };
    saved.value = !props.rule;
    form.transform((data) => ({ ...data, trigger: clean(), start }));
    if (props.rule) form.patch(route('aftersales.update', props.rule.id), options);
    else form.post(route('aftersales.store'), options);
}
const cancel = () => (form.reset(), form.clearErrors(), (editing.value = false));
const flip = () => router.post(route('aftersales.toggle', props.rule.id), {}, { preserveScroll: true });
const submit = () => router.post(route('aftersales.submit', props.rule.id), {}, { preserveScroll: true });
const test = () =>
    router.post(route('aftersales.test'), { channel: form.channel, message: form.message }, { preserveScroll: true, preserveState: true });
async function remove() {
    if (await ask(`Delete ${props.rule.name}?`, { action: 'Delete', danger: true }))
        router.delete(route('aftersales.destroy', props.rule.id));
}
const writing = ref(false);
async function write() {
    writing.value = true;
    try {
        form.message = (await postJson(route('aftersales.write'), { segment: form.segment, current: form.message })).text;
        if (!form.name) form.name = group.value?.key ? group.value.name : 'A message to past travellers';
    } catch (error) {
        notice(error.message, 'error');
    }
    writing.value = false;
}
const put = (word) => (form.message = `${form.message}${form.message && !form.message.endsWith(' ') ? ' ' : ''}{${word}}`);
const approval = computed(() => (props.rule && props.rule.message === form.message ? props.rule.approval : { state: 'none', note: null }));
const done = computed(() => Boolean(props.rule?.completed_at));
const steps = computed(() => ['name', 'who', 'how', ...(form.channel === 'whatsapp' ? ['approval'] : []), 'text', 'when']);
const n = (key) => steps.value.indexOf(key) + 1;
</script>

<template>
    <PageHead
        :title="rule ? rule.name : isAuto ? 'New automation' : 'One message'"
        :back="{ href: route('aftersales.index', { tab: type }), label: 'After-sales' }"
        :sub="isAuto ? 'It runs by itself, each time someone fits.' : 'It goes out once, to the group you pick.'"
    >
        <template v-if="editing">
            <button v-if="rule" type="button" class="btn btn-ghost" @click="cancel">Cancel</button>
            <button v-else-if="starts" type="button" class="btn btn-ghost" :disabled="form.processing" @click="save(false)">
                Save as draft
            </button>
            <button type="button" class="btn btn-cta" :disabled="form.processing" @click="save(true)">
                <Icon name="check" />{{ rule ? 'Save' : starts ? (isAuto ? 'Turn it on' : 'Schedule it') : 'Save' }}
            </button>
        </template>
        <template v-else>
            <button
                v-if="may && !rule.results.sent"
                type="button"
                class="btn btn-ghost btn-icon"
                aria-label="Delete"
                title="Delete"
                @click="remove"
            >
                <Icon name="trash" />
            </button>
            <button v-if="starts && !done" type="button" class="btn btn-ghost" @click="flip">
                <Icon :name="rule.enabled ? 'player-pause' : 'player-play'" />{{
                    rule.enabled ? 'Switch off' : isAuto ? 'Turn it on' : 'Schedule it'
                }}
            </button>
            <button v-if="may && !done" type="button" class="btn btn-cta" @click="editing = true"><Icon name="pencil" />Edit</button>
        </template>
    </PageHead>

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_330px]">
        <div class="flex min-w-0 flex-col gap-3">
            <fieldset class="flex min-w-0 flex-col gap-3" :disabled="!editing">
                <section class="card flex gap-4">
                    <span class="step">{{ n('name') }}</span>
                    <div class="min-w-0 flex-1">
                        <h2 class="h3">Name</h2>
                        <p class="hint mb-2.5">So you find it again in the list.</p>
                        <input
                            v-model="form.name"
                            class="input max-w-md"
                            maxlength="80"
                            aria-label="Name"
                            :placeholder="isAuto ? 'For example: Birthday wish' : 'For example: Happy Diwali'"
                        />
                        <p v-if="form.errors.name" class="error">{{ form.errors.name }}</p>
                    </div>
                </section>
                <section class="card flex gap-4">
                    <span class="step">{{ n('who') }}</span>
                    <div class="min-w-0 flex-1">
                        <h2 class="h3">Who gets it</h2>
                        <p class="hint mb-2.5">A group. People move in and out of it by themselves.</p>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="s in segments"
                                :key="s.key ?? 'all'"
                                type="button"
                                class="chip"
                                :class="{ on: form.segment === s.key }"
                                :title="s.why"
                                @click="form.segment = s.key"
                            >
                                {{ s.name }}<span class="num opacity-60">{{ s.count }}</span>
                            </button>
                        </div>
                        <p class="mt-3 flex flex-wrap items-center gap-1.5">
                            <span v-for="name in fits.names" :key="name" class="badge tone-gray">{{ name }}</span><span
                                v-if="fits.group > fits.names.length"
                                class="hint"
                                >and {{ fits.group - fits.names.length }} more</span
                            ><span v-if="!fits.group" class="hint">Nobody fits this group today.</span>
                        </p>
                    </div>
                </section>
                <section class="card flex gap-4">
                    <span class="step">{{ n('how') }}</span>
                    <div class="min-w-0 flex-1">
                        <h2 class="h3">How it goes out</h2>
                        <div class="mt-2.5 flex flex-wrap gap-1.5">
                            <button
                                v-for="c in channels"
                                :key="c.key"
                                type="button"
                                class="chip"
                                :class="{ on: form.channel === c.key }"
                                :disabled="!c.ready"
                                @click="form.channel = c.key"
                            >
                                <Icon :name="names[c.key].icon" :size="14" />{{ names[c.key].label
                                }}<span v-if="!c.ready" class="opacity-60">not connected</span>
                            </button>
                        </div>
                        <p class="hint mt-2">
                            Instagram and Messenger only allow an answer within 24 hours, so a business can’t write first there.
                            <Link v-if="can('settings')" :href="route('settings.show', { tab: 'connections' })" class="link"
                                >Connections</Link
                            >
                        </p>
                    </div>
                </section>
            </fieldset>
            <section v-if="form.channel === 'whatsapp'" class="card flex gap-4 max-sm:flex-wrap">
                <span class="step">{{ n('approval') }}</span>
                <div class="min-w-0 flex-1">
                    <h2 class="h3">WhatsApp approval</h2>
                    <p class="mt-1.5 flex flex-wrap items-center gap-2.5">
                        <span class="badge" :class="`tone-${approvals[approval.state].tone}`"
                            ><Icon :name="approvals[approval.state].icon" :size="12" />{{ approvals[approval.state].label }}</span
                        ><span class="hint">{{ approval.note ?? approvals[approval.state].text }}</span>
                    </p>
                </div>
                <button
                    v-if="may && rule && ['none', 'rejected'].includes(approval.state) && rule.message === form.message"
                    type="button"
                    class="btn btn-ghost btn-sm self-center"
                    :disabled="editing"
                    @click="submit"
                >
                    <Icon name="send" :size="14" />Send for approval
                </button>
            </section>
            <fieldset class="flex min-w-0 flex-col gap-3" :disabled="!editing">
                <section class="card flex gap-4">
                    <span class="step">{{ n('text') }}</span>
                    <div class="min-w-0 flex-1">
                        <h2 class="h3">What it says</h2>
                        <p class="hint mb-2.5">Name, place and occasion are filled in for each person.</p>
                        <textarea
                            v-model="form.message"
                            class="input"
                            rows="5"
                            maxlength="1000"
                            aria-label="Message"
                            placeholder="Write it the way you would say it"
                        />
                        <p v-if="form.errors.message" class="error">{{ form.errors.message }}</p>
                        <div v-if="editing" class="mt-2 flex flex-wrap items-center gap-1.5">
                            <button v-for="word in ['name', 'dest', 'occasion']" :key="word" type="button" class="chip" @click="put(word)">
                                + {{ { name: 'Name', dest: 'Place', occasion: 'Occasion' }[word] }}</button
                            ><span class="flex-1" /><button type="button" class="btn btn-ghost btn-sm" :disabled="writing" @click="write">
                                <Icon name="sparkles" :size="14" />{{
                                    writing ? 'Writing…' : form.message ? 'Write it better' : 'Write it for me'
                                }}</button
                            ><button type="button" class="btn btn-ghost btn-sm" :disabled="!form.message" @click="test">
                                <Icon name="send" :size="14" />Send a test to me
                            </button>
                        </div>
                    </div>
                </section>
                <section class="card flex gap-4">
                    <span class="step">{{ n('when') }}</span>
                    <div class="min-w-0 flex-1">
                        <h2 class="h3">When it goes out</h2>
                        <p class="hint mb-2.5">
                            {{ isAuto ? 'At 10 in the morning, on the right day for each person.' : 'Once, on the day you pick.' }}
                        </p>
                        <div v-if="isAuto" class="mb-3 flex flex-wrap gap-1.5">
                            <button
                                v-for="(label, key) in kinds"
                                :key="key"
                                type="button"
                                class="chip"
                                :class="{ on: form.trigger.kind === key }"
                                @click="form.trigger.kind = key"
                            >
                                {{ label }}
                            </button>
                        </div>
                        <label v-if="form.trigger.kind === 'after_trip'" class="flex items-center gap-2.5 text-[13px]"
                            ><input
                                v-model="form.trigger.days"
                                type="number"
                                min="0"
                                max="60"
                                class="input input-sm w-20"
                                aria-label="Days after they get home"
                            />days after they get home</label
                        >
                        <label v-else-if="form.trigger.kind === 'quiet'" class="flex items-center gap-2.5 text-[13px]"
                            ><input
                                v-model="form.trigger.months"
                                type="number"
                                min="1"
                                max="48"
                                class="input input-sm w-20"
                                aria-label="Quiet months"
                            />months without a trip</label
                        >
                        <div v-else-if="form.trigger.kind === 'on_day'" class="flex flex-wrap gap-1.5">
                            <button
                                v-for="[key, label] in [
                                    [null, 'Birthday and anniversary'],
                                    ['birthday', 'Birthday only'],
                                    ['anniversary', 'Anniversary only'],
                                ]"
                                :key="label"
                                type="button"
                                class="chip"
                                :class="{ on: (form.trigger.occasion ?? null) === key }"
                                @click="form.trigger.occasion = key"
                            >
                                {{ label }}
                            </button>
                        </div>
                        <div v-else class="flex flex-wrap gap-3">
                            <label><span class="label">Date</span><input v-model="form.trigger.date" type="date" class="input" /></label
                            ><label
                                ><span class="label">Time</span
                                ><input v-model="form.trigger.time" type="time" min="09:00" max="20:30" class="input"
                            /></label>
                        </div>
                        <p
                            v-for="key in ['trigger.kind', 'trigger.days', 'trigger.months', 'trigger.date', 'trigger.time'].filter(
                                (k) => form.errors[k],
                            )"
                            :key="key"
                            class="error"
                        >
                            {{ form.errors[key] }}
                        </p>
                        <p v-if="['quiet', 'date'].includes(form.trigger.kind)" class="panel mt-3 text-[12.5px] text-ink2">
                            <Icon name="shield-check" :size="15" class="mr-1 inline" />It skips people you are talking to now, people with a
                            trip ahead, and anyone who already had {{ plural(maxPerMonth, 'offer') }} in 30 days.
                        </p>
                    </div>
                </section>
            </fieldset>
        </div>

        <aside class="flex flex-col gap-3 xl:sticky xl:top-24">
            <p v-if="rule && !editing" class="flex items-center gap-2 rounded-2xl bg-g50 px-4 py-3 text-[13px] text-brand">
                <Icon :name="done ? 'circle-check' : 'lock'" />{{
                    done ? `It went out ${ago(rule.completed_at)}.` : may ? 'Press Edit to change it.' : 'Your role can look, not change.'
                }}
            </p>
            <section class="card">
                <h2 class="h3 mb-2.5">Preview</h2>
                <div class="rounded-2xl bg-soft p-3.5">
                    <p class="rounded-2xl rounded-br-md bg-g100 px-3.5 py-2.5 text-[13px] whitespace-pre-line">{{ example }}</p>
                </div>
            </section>
            <section class="card">
                <h2 class="h3 mb-1">In short</h2>
                <ul class="rows text-[13px]">
                    <li>
                        <span class="text-ink3">Goes to</span><b class="text-right font-medium">{{ group?.name }}</b>
                    </li>
                    <li>
                        <span class="text-ink3">People in it now</span><b class="num font-medium">{{ fits.group }}</b>
                    </li>
                    <li v-if="isAuto">
                        <span class="text-ink3">Due today</span><b class="num font-medium">{{ fits.today }}</b>
                    </li>
                    <li>
                        <span class="text-ink3">When</span><b class="text-right font-medium">{{ whenText(form.trigger) }}</b>
                    </li>
                </ul>
            </section>
            <section v-if="rule" class="card">
                <h2 class="h3 mb-1">Results so far</h2>
                <ul class="rows text-[13px]">
                    <li v-for="(label, key) in { sent: 'Sent', opened: 'Opened', replied: 'Replied', booked: 'Bookings' }" :key="key">
                        <span class="text-ink3">{{ label }}</span><b class="num font-medium">{{ rule.results[key] }}</b>
                    </li>
                </ul>
                <details v-if="rule.last.length" class="mt-2 text-[12.5px]">
                    <summary class="cursor-pointer text-ink3">Who got it last</summary>
                    <ul class="mt-1.5 flex flex-col gap-1">
                        <li v-for="o in rule.last" :key="o.id" class="flex justify-between gap-2">
                            <Link v-if="can('customers')" :href="route('customers.show', o.customer.id)" class="link">{{
                                o.customer.name
                            }}</Link><span v-else>{{ o.customer.name }}</span
                            ><span class="hint">{{ o.booked ? 'booked' : o.replied ? 'replied' : o.opened ? 'opened' : ago(o.at) }}</span>
                        </li>
                    </ul>
                </details>
            </section>
        </aside>
    </div>
</template>
