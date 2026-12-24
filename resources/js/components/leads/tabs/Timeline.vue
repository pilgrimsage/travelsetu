<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { can, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { dateTime, dayKey, longDate, plural, time } from '@/lib/format';
import { eventKinds } from '@/lib/words';

const props = defineProps({ lead: { type: Object, required: true }, data: { type: Object, required: true } });
const filter = ref('all');
const adding = ref(false);
const form = useForm({ kind: 'agreed', title: '', body: '' });
const filters = [
    ['all', 'All'],
    ['agreed', 'Agreed'],
    ['money', 'Money'],
    ['sent', 'Sent'],
    ['chats', 'Chats'],
    ['calls', 'Calls'],
];
const inFilter = (event, key) => key === 'all' || (key === 'agreed' ? event.agreed : eventKinds[event.kind]?.group === key);
const days = computed(() => {
    const groups = [];
    props.data.events
        .filter((event) => inFilter(event, filter.value))
        .forEach((event) => {
            const day = dayKey(event.at);
            if (groups.at(-1)?.day !== day) groups.push({ day, events: [] });
            groups.at(-1).events.push(event);
        });

    return groups;
});
const agree = (event) => router.post(route('leads.events.agree', [props.lead.id, event.id]), {}, { preserveScroll: true });
async function lock() {
    if (
        await ask('Lock this record as proof?', {
            text: `${plural(props.data.open, 'entry', 'entries')} will be frozen with your name and the time. Nobody can change them after that, not even you.`,
            action: 'Lock it',
        })
    )
        router.post(route('leads.events.lock', props.lead.id), {}, { preserveScroll: true });
}
const save = () =>
    form.post(route('leads.events.store', props.lead.id), {
        preserveScroll: true,
        onSuccess: () => ((adding.value = false), form.reset()),
    });
</script>

<template>
    <div class="flex flex-col gap-4">
        <section class="card deep">
            <h2 class="font-serif text-[20px]">The whole story in a minute</h2>
            <p class="mt-1.5 text-[13.5px] leading-relaxed text-g100">{{ data.summary }}</p>
            <p v-if="data.next" class="mt-2.5 text-[13px]"><b>Next:</b> {{ data.next }}</p>
            <div class="mt-4 flex flex-wrap items-center gap-2">
                <a :href="route('leads.proof', lead.id)" target="_blank" class="btn btn-sm bg-white/15 text-white hover:bg-white/25"
                    ><Icon name="file-certificate" :size="15" />Proof as PDF</a
                ><button
                    v-if="can('leads', MAKE) && data.open"
                    type="button"
                    class="btn btn-sm bg-white/15 text-white hover:bg-white/25"
                    @click="lock"
                >
                    <Icon name="lock" :size="15" />Lock as proof</button
                ><span class="text-[12px] text-g200">{{
                    data.locked
                        ? `${plural(data.locked, 'entry', 'entries')} locked, last on ${dateTime(data.last_lock)}`
                        : 'Nothing is locked yet'
                }}</span>
            </div>
        </section>
        <section class="card">
            <header class="mb-3 flex flex-wrap items-center gap-1.5">
                <button
                    v-for="[key, label] in filters"
                    :key="key"
                    type="button"
                    class="chip"
                    :class="{ on: filter === key }"
                    @click="filter = key"
                >
                    {{ label }}<span class="opacity-60">{{ data.events.filter((e) => inFilter(e, key)).length }}</span></button
                ><button v-if="can('leads', MAKE)" type="button" class="btn btn-soft btn-sm ml-auto" @click="adding = true">
                    <Icon name="plus" :size="14" />Add an entry
                </button>
            </header>
            <Empty v-if="!days.length" small icon="timeline-event" title="Nothing here yet" />
            <div v-for="group in days" :key="group.day" class="mb-4 last:mb-0">
                <h3 class="eyebrow mb-1.5">{{ longDate(group.day) }}</h3>
                <ol class="relative border-l-2 border-line pl-5">
                    <li v-for="event in group.events" :key="event.id" class="relative pb-4 last:pb-0">
                        <span
                            class="absolute top-0.5 -left-[33px] flex size-6 items-center justify-center rounded-full ring-4 ring-card"
                            :class="event.agreed ? 'bg-g500 text-white' : 'bg-g100 text-brand'"
                            ><Icon :name="eventKinds[event.kind]?.icon ?? 'circle-dot'" :size="13"
                        /></span>
                        <div class="flex flex-wrap items-start gap-x-3">
                            <div class="min-w-0 flex-1">
                                <p class="text-[13.5px] font-medium">
                                    {{ event.title }}<span v-if="event.agreed" class="badge tone-green ml-2">Agreed</span
                                    ><Icon
                                        v-if="event.locked_at"
                                        name="lock"
                                        :size="13"
                                        class="ml-1.5 inline text-mut"
                                        :aria-label="`Locked by ${event.locked_by}`"
                                    />
                                </p>
                                <p v-if="event.body" class="mt-0.5 text-[13px] whitespace-pre-line text-ink2">{{ event.body }}</p>
                                <p class="hint">{{ time(event.at) }}{{ event.by ? `, ${event.by}` : '' }}</p>
                            </div>
                            <button
                                v-if="!event.locked_at && can('leads', MAKE)"
                                type="button"
                                class="btn btn-plain btn-sm"
                                @click="agree(event)"
                            >
                                {{ event.agreed ? 'Not agreed' : 'Mark agreed' }}
                            </button>
                        </div>
                    </li>
                </ol>
            </div>
        </section>
        <Modal v-model:open="adding" title="Add to the timeline" sub="For something that happened outside TravelSetu." width="460px">
            <form id="event-form" class="flex flex-col gap-4" @submit.prevent="save">
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="[key, label] in [
                            ['agreed', 'They agreed'],
                            ['sent', 'We sent'],
                            ['money', 'Money'],
                            ['call', 'Call'],
                            ['note', 'Other'],
                        ]"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: form.kind === key }"
                        @click="form.kind = key"
                    >
                        {{ label }}
                    </button>
                </div>
                <Field v-slot="{ id }" label="What happened" :error="form.errors.title"
                    ><input :id="id" v-model="form.title" class="input" required
                /></Field>
                <Field v-slot="{ id }" label="Details" optional><textarea :id="id" v-model="form.body" class="input" rows="3" /></Field>
            </form>
            <template #foot
                ><button type="button" class="btn btn-ghost" @click="adding = false">Cancel</button
                ><button form="event-form" class="btn btn-cta" :disabled="form.processing">Add</button></template
            >
        </Modal>
    </div>
</template>
