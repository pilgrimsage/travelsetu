<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import Needs from '@/components/documents/Needs.vue';
import PackBox from '@/components/documents/PackBox.vue';
import PaperForm from '@/components/documents/PaperForm.vue';
import Paperwork from '@/components/documents/Paperwork.vue';
import TravellerForm from '@/components/documents/TravellerForm.vue';
import Avatar from '@/components/ui/Avatar.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Field from '@/components/ui/Field.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { allows, can, CHECK, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { date, dateTime, daysUntil, people, plural } from '@/lib/format';
import { paperIcons } from '@/lib/words';

const props = defineProps({
    trip: Object,
    customer: Object,
    readiness: Object,
    travellers: Array,
    types: Array,
    deliveries: Array,
    sending: Object,
});
const maker = can('documents', MAKE) && allows('documents');
const checker = can('documents', CHECK) && allows('documents');
const box = reactive({ paper: false, traveller: false, work: false, pack: false, ask: false, reject: false });
const picked = reactive({ traveller: null, paper: null, type: null });
const stops = computed(() => props.readiness.checks.filter((c) => c.level === 'stop'));

/** What each traveller has, plus a line for every needed paper they do not have. */
const rows = computed(() =>
    props.travellers.map((t) => {
        const needed = props.readiness.needs.filter((n) => n.required && !n.by_hand && !t.papers.some((p) => p.type === n.type));
        const isNeeded = (type) => props.readiness.needs.some((n) => n.required && n.type === type);
        const papers = [
            ...t.papers.map((p) => ({ ...p, needed: isNeeded(p.type) })),
            ...needed.map((n) => ({ id: `need-${n.type}`, type: n.type, label: n.label, status: 'missing', needed: true, empty: true })),
        ];
        papers.sort((a, b) => b.needed - a.needed);

        return { ...t, list: papers, pending: papers.filter((p) => p.needed && !['received', 'verified'].includes(p.status)).length };
    }),
);
const checksFor = (traveller, type) => props.readiness.checks.filter((c) => c.traveller_id === traveller.id && c.type === type);
const collect = (traveller, paper = null, type = null) => (
    Object.assign(picked, { traveller, paper: paper?.empty ? null : paper, type: paper?.type ?? type }),
    (box.paper = true)
);
const edit = (traveller = null) => ((picked.traveller = traveller), (box.traveller = true));
const review = (paper) =>
    router.post(route('documents.papers.review', [props.trip.id, paper.id]), { accept: true }, { preserveScroll: true });
const rejecting = useForm({ accept: false, note: '' });
const startReject = (paper) => ((picked.paper = paper), rejecting.reset(), (box.reject = true));
const reject = () =>
    rejecting.post(route('documents.papers.review', [props.trip.id, picked.paper.id]), {
        preserveScroll: true,
        onSuccess: () => (box.reject = false),
    });
async function removePaper(paper) {
    if (await ask(`Remove this ${paper.label.toLowerCase()}?`, { text: 'The file is deleted for good.', action: 'Remove', danger: true }))
        router.delete(route('documents.papers.destroy', [props.trip.id, paper.id]), { preserveScroll: true });
}
async function removeTraveller(t) {
    if (await ask(`Remove ${t.name}?`, { text: 'Their papers are deleted for good.', action: 'Remove', danger: true }))
        router.delete(route('documents.travellers.destroy', [props.trip.id, t.id]), { preserveScroll: true });
}
const facts = computed(() => [
    ['Customer', props.customer.name],
    ['Kind of trip', props.trip.group_type ?? 'Not set'],
    ['People', people(props.trip.adults, props.trip.children)],
    ['Starts', date(props.trip.starts_on)],
    ['Ends', date(props.trip.ends_on)],
    ['Length', plural(props.trip.nights + 1, 'day')],
    ['Received', `${props.readiness.received} of ${props.readiness.total}`],
    [
        'Itinerary',
        props.trip.signed_at ? `Signed by ${props.trip.signed_by}` : props.readiness.papers.own.find((p) => p.key === 'itinerary').why,
    ],
    [
        'Pack',
        props.trip.sent_at ? `Sent ${dateTime(props.trip.sent_at)}` : props.trip.approved_at ? 'Approved, not sent' : 'Not approved yet',
    ],
]);
</script>

<template>
    <PageHead :title="customer.name" :back="{ href: route('documents.index'), label: 'All documents' }">
        <template #sub
            >{{ trip.title }},
            {{
                daysUntil(trip.starts_on) > 0
                    ? `leaves ${date(trip.starts_on)}, in ${plural(daysUntil(trip.starts_on), 'day')}`
                    : `${date(trip.starts_on)} to ${date(trip.ends_on)}`
            }}, {{ people(trip.adults, trip.children) }}
            <span class="ml-1.5 inline-flex gap-1.5 align-middle"><StatusBadge set="packState" :value="readiness.state" /></span
        ></template>
        <button type="button" class="btn btn-ghost" @click="box.work = true"><Icon name="files" />Paperwork</button>
        <button v-if="maker && readiness.received < readiness.total" type="button" class="btn btn-ghost" @click="box.ask = true">
            <Icon name="message" />Ask for missing
        </button>
        <button v-if="checker" type="button" class="btn btn-cta" @click="box.pack = true">
            <Icon name="send" />{{ trip.sent_at ? 'Send again' : 'Send the pack' }}
        </button>
    </PageHead>

    <section v-if="stops.length" class="mb-4 rounded-2xl bg-red-bg px-5 py-3.5 text-[13px] text-red">
        <b class="flex items-center gap-2"
            ><Icon name="alert-triangle" :size="16" />{{
                stops.length === 1 ? 'One thing blocks this pack' : `${stops.length} things block this pack`
            }}</b
        >
        <p v-for="c in stops" :key="c.detail" class="mt-1">{{ c.title }}. {{ c.detail }}</p>
    </section>

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
        <section class="card card-flush">
            <header class="flex items-center justify-between px-5 pt-4 pb-3">
                <h2 class="h3">What has to be collected</h2>
                <button v-if="maker" type="button" class="btn btn-ghost btn-sm" @click="edit()">
                    <Icon name="user-plus" :size="15" />Add a traveller
                </button>
            </header>
            <div v-for="t in rows" :key="t.id" class="border-t border-line">
                <div class="flex flex-wrap items-center gap-3 bg-soft/60 px-5 py-3">
                    <Avatar :name="t.name" :size="36" />
                    <div class="min-w-0 flex-1">
                        <p class="font-semibold">{{ t.name }}</p>
                        <p class="hint">
                            {{ t.is_lead ? 'Lead traveller' : (t.relation ?? 'Traveller')
                            }}{{ t.ticket_name ? `, ticket issued to ${t.ticket_name}` : '' }}
                        </p>
                    </div>
                    <span class="badge" :class="t.pending ? 'tone-amber' : 'tone-green'">{{
                        t.pending ? `${t.pending} open` : 'All in'
                    }}</span><button v-if="maker" type="button" class="btn btn-soft btn-sm" @click="collect(t)">
                        <Icon name="plus" :size="14" />Add</button
                    ><Menu v-if="maker" width="190px" :label="`More for ${t.name}`"
                        ><button type="button" class="item" @click="edit(t)"><Icon name="pencil" />Edit traveller</button
                        ><button v-if="!t.is_lead" type="button" class="item danger" @click="removeTraveller(t)">
                            <Icon name="trash" />Remove
                        </button></Menu
                    >
                </div>
                <ul>
                    <li v-for="p in t.list" :key="p.id" class="flex flex-wrap gap-x-4 gap-y-2.5 border-t border-line px-5 py-3.5">
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-soft text-ink3"
                            ><Icon :name="paperIcons[p.type] ?? 'file'" :size="17"
                        /></span>
                        <div class="min-w-0 flex-1 basis-52 text-[13px]">
                            <p class="font-semibold">
                                {{ p.label }}<span class="hint font-normal">{{ p.needed ? '' : ', extra' }}</span>
                            </p>
                            <p class="hint">
                                {{
                                    [
                                        p.number,
                                        p.expires_on && `valid until ${date(p.expires_on)}`,
                                        p.file,
                                        p.from_traveller && 'uploaded by the traveller',
                                        p.verified_by && `checked by ${p.verified_by}`,
                                    ]
                                        .filter(Boolean)
                                        .join(', ') || (p.needed ? 'Needed for this trip' : 'No details yet')
                                }}
                            </p>
                            <p v-if="p.note" class="mt-0.5" :class="p.status === 'rejected' ? 'text-red' : 'text-ink2'">{{ p.note }}</p>
                            <p
                                v-for="c in checksFor(t, p.type)"
                                :key="c.detail"
                                class="mt-1.5 rounded-xl px-3 py-1.5 text-[12.5px]"
                                :class="c.level === 'stop' ? 'bg-red-bg text-red' : 'bg-amber-bg text-amber'"
                            >
                                {{ c.detail }}
                            </p>
                        </div>
                        <div class="flex w-full flex-wrap items-center gap-1.5 sm:w-auto sm:flex-col sm:items-end">
                            <StatusBadge set="documentStatus" :value="p.status" />
                            <span class="flex flex-wrap items-center gap-1.5">
                                <a
                                    v-if="p.file"
                                    :href="route('documents.file', [trip.id, p.id])"
                                    target="_blank"
                                    rel="noopener"
                                    class="btn btn-ghost btn-sm"
                                    ><Icon name="eye" :size="14" />View</a
                                >
                                <button
                                    v-if="checker && p.status === 'received'"
                                    type="button"
                                    class="btn btn-soft btn-sm"
                                    @click="review(p)"
                                >
                                    <Icon name="check" :size="14" />It is right
                                </button>
                                <button v-if="maker" type="button" class="btn btn-ghost btn-sm" @click="collect(t, p)">
                                    {{ p.empty ? 'Collect' : 'Details' }}
                                </button>
                                <Menu v-if="maker && !p.empty" width="190px" :label="`More for ${p.label}`"
                                    ><button
                                        v-if="checker && ['received', 'verified'].includes(p.status)"
                                        type="button"
                                        class="item"
                                        @click="startReject(p)"
                                    >
                                        <Icon name="circle-x" />Reject it</button
                                    ><button type="button" class="item danger" @click="removePaper(p)">
                                        <Icon name="trash" />Remove
                                    </button></Menu
                                >
                            </span>
                        </div>
                    </li>
                </ul>
            </div>
            <footer class="flex flex-wrap gap-x-6 gap-y-1 border-t border-line bg-soft px-5 py-3 text-[13px]">
                <span
                    >Received <b class="num">{{ readiness.received }}</b></span
                ><span
                    >Still open <b class="num text-amber">{{ readiness.total - readiness.received }}</b></span
                ><span
                    >Pack ready <b class="num text-brand">{{ readiness.percent }}%</b></span
                >
            </footer>
        </section>
        <aside class="flex flex-col gap-4">
            <Needs :trip="trip" :needs="readiness.needs" :types="types" />
            <section class="card">
                <h2 class="h3 mb-1">About this pack</h2>
                <ul class="rows text-[13px]">
                    <li v-for="[label, value] in facts" :key="label">
                        <span class="text-ink3">{{ label }}</span><b class="text-right font-medium">{{ value }}</b>
                    </li>
                </ul>
                <CopyButton
                    :text="trip.portal"
                    class="btn btn-ghost btn-sm mt-3 w-full"
                    message="The link to the traveller's page is copied."
                    >Copy the traveller's link</CopyButton
                >
            </section>
        </aside>
    </div>

    <PaperForm
        v-model:open="box.paper"
        :trip="trip"
        :traveller="picked.traveller"
        :paper="picked.paper"
        :type="picked.type"
        :types="types"
    />
    <TravellerForm v-model:open="box.traveller" :trip="trip" :traveller="picked.traveller" />
    <Paperwork v-model:open="box.work" :trip="trip" :papers="readiness.papers" :deliveries="deliveries" />
    <PackBox v-model:open="box.pack" :trip="trip" :readiness="readiness" :data="sending" mode="pack" />
    <PackBox v-model:open="box.ask" :trip="trip" :readiness="readiness" :data="sending" mode="ask" />
    <Modal v-model:open="box.reject" :title="`Reject this ${picked.paper?.label.toLowerCase()}?`" width="440px"
        ><form id="reject-form" @submit.prevent="reject">
            <Field
                v-slot="{ id }"
                label="What is wrong with it"
                hint="It is shown to the traveller when they open their page."
                :error="rejecting.errors.note"
            >
                <textarea
                    :id="id"
                    v-model="rejecting.note"
                    class="input"
                    rows="3"
                    maxlength="500"
                    placeholder="The photo is blurred. Please take it in daylight."
                    required
                />
            </Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="box.reject = false">Cancel</button
            ><button form="reject-form" class="btn btn-danger" :disabled="rejecting.processing">Reject</button></template
        ></Modal
    >
</template>
