<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import LookPanel from '@/components/itineraries/LookPanel.vue';
import Paper from '@/components/itineraries/Paper.vue';
import PhotoLibrary from '@/components/itineraries/PhotoLibrary.vue';
import PricePanel from '@/components/itineraries/PricePanel.vue';
import SendBox from '@/components/itineraries/SendBox.vue';
import TripDetails from '@/components/itineraries/TripDetails.vue';
import { changeDays, usePhotos } from '@/components/itineraries/editor';
import CopyButton from '@/components/ui/CopyButton.vue';
import Field from '@/components/ui/Field.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { can, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { ago, date, dateTime, money, people, plural } from '@/lib/format';
import { buildDocument, completeContent, copyOf, priceOf } from '@/lib/itinerary';
import { useUnsaved } from '@/lib/unsaved';
import { channels as channelNames, versionStatus } from '@/lib/words';

const props = defineProps({
    version: Object,
    versions: Array,
    lead: Object,
    channels: Array,
    blockers: Array,
    message: String,
    prices: Array,
    template: Object,
    mayEditMaster: Boolean,
    photos: Array,
    plans: Array,
    desk: Object,
});
const mayEdit = computed(() => can('itineraries', MAKE));
const fields = [
    'currency',
    'adults',
    'children',
    'price_item_id',
    'base_price',
    'supplier_cost',
    'discount_type',
    'discount_value',
    'discount_reason',
    'show_original_price',
];
const read = (v) => ({
    ...Object.fromEntries(fields.map((key) => [key, v[key]])),
    discount_type: v.discount_type ?? 'amount',
    content: completeContent(v.content),
    options: copyOf(v.options),
});
const draft = reactive(read(props.version));
const clean = ref(JSON.stringify(draft));
const isDirty = computed(() => JSON.stringify(draft) !== clean.value);
const editing = ref(false);
const panel = ref(null);
const errors = ref({});
const saving = ref(false);
const reset = () => (Object.assign(draft, read(props.version)), (clean.value = JSON.stringify(draft)), (errors.value = {}));
watch(() => [props.version.id, props.version.updated_at], reset);
useUnsaved(() => isDirty.value && !saving.value);

const doc = computed(() => buildDocument(draft, props.desk, { validUntil: props.version.valid_until }));
const look = computed(() => props.desk.designs[draft.options.design] ?? props.desk.designs.journal);
const nights = computed(() => draft.content.days.length - 1);
const pricedNights = computed(() => props.prices.find((p) => p.id === draft.price_item_id)?.nights ?? null);
/** Details nobody filled in yet. The traveller reads plain words there, never a blank. */
const unknown = computed(() => {
    const { travel_date: dates, hotel, pickup, drop, vehicle } = draft.content.trip;

    return Object.entries({ dates, hotel, pickup, drop, vehicle })
        .filter(([key, value]) => !value && (draft.options.fields?.[key] ?? true))
        .map(([key]) => props.desk.fields[key].label.toLowerCase());
});
const older = computed(() => props.versions.length - 1);
const isNewest = computed(() => props.versions[0]?.id === props.version.id);
const loss = computed(() => {
    const each = priceOf(draft).perPerson;

    return draft.supplier_cost && each ? Math.max(0, draft.supplier_cost - each) * (draft.adults + draft.children) : 0;
});
const { busy, library, upload, choose, pick } = usePhotos(() => draft.content);

function save(after) {
    if (!isDirty.value) return after?.();
    saving.value = true;
    router.patch(route('itineraries.update', props.version.id), copyOf(draft), {
        preserveScroll: true,
        onSuccess: () => ((errors.value = {}), after?.()),
        onError: (found) => (errors.value = found),
        onFinish: () => (saving.value = false),
    });
}
const finish = () => save(() => ((editing.value = false), (panel.value = null)));
async function discard() {
    if (
        !isDirty.value ||
        (await ask('Drop your changes?', { text: 'The plan goes back to how it was saved.', action: 'Drop them', danger: true }))
    ) {
        reset();
        editing.value = false;
        panel.value = null;
    }
}
const openPanel = (name) => ((panel.value = panel.value === name ? null : name), (editing.value = true));

/* Boxes */
const box = reactive({ send: false, chat: false, copy: false, plans: false });
const send = () => save(() => (box.send = true));
const copy = reactive({ nickname: '', category: '', is_favourite: false, for_lead: true });
const copyErrors = ref({});
const openCopy = () =>
    save(
        () => (
            Object.assign(copy, {
                nickname: `${props.version.title}, ${props.lead?.name ?? ''}`.replace(/, $/, ''),
                category: '',
                is_favourite: false,
                for_lead: true,
            }),
            (copyErrors.value = {}),
            (box.copy = true)
        ),
    );
const saveCopy = () =>
    router.post(
        route('itineraries.copy', props.version.id),
        { ...copy },
        { preserveScroll: true, onSuccess: () => (box.copy = false), onError: (e) => (copyErrors.value = e) },
    );
const saveMaster = () =>
    save(
        async () =>
            (await ask(`Change the master ${props.template.name}?`, {
                text: 'Every new itinerary made from it will start with this text. Names, dates and prices of this traveller are not copied.',
                action: 'Change the master',
            })) && router.post(route('itineraries.copy', props.version.id), { master: true }, { preserveScroll: true }),
    );
const openPlans = () => ((box.plans = true), props.plans || router.reload({ only: ['plans'] }));
const query = ref('');
const plans = computed(() =>
    (props.plans ?? []).filter(
        (p) => !query.value || `${p.name} ${p.nickname ?? ''} ${p.destination}`.toLowerCase().includes(query.value.toLowerCase()),
    ),
);
// The new itinerary opens on this same page, so nothing of the old one may stay open.
const usePlan = (id) => router.post(route('itineraries.start'), { template_id: id, lead_id: props.lead.id }, { preserveState: 'errors' });
async function remove() {
    if (await ask('Remove this itinerary?', { text: 'It was never sent, so nobody has seen it.', action: 'Remove', danger: true }))
        router.delete(route('itineraries.destroy', props.version.itinerary_id));
}
if (new URLSearchParams(usePage().url.split('?')[1]).has('edit') && mayEdit.value) editing.value = true;
</script>

<template>
    <PageHead :title="version.title" :back="{ href: route('itineraries.index', { tab: 'sent' }), label: 'Itineraries' }">
        <template #sub
            ><span class="flex flex-wrap items-center gap-x-2 gap-y-1"
                ><span class="badge tone-green">Version {{ version.number }}{{ isNewest ? ', newest' : '' }}</span
                ><span v-if="older" class="hint">{{ plural(older, 'other version') }}</span
                ><span v-if="lead"
                    >Made for <Link v-if="can('leads')" :href="route('leads.show', lead.id)" class="link">{{ lead.name }}</Link><b v-else>{{
                        lead.name
                    }}</b></span
                ></span
            ></template
        >
        <button v-if="lead?.summary || lead?.requests" type="button" class="btn btn-ghost" @click="box.chat = true">
            <Icon name="messages" />Chat summary
        </button>
        <template v-if="mayEdit">
            <button v-if="!editing" type="button" class="btn btn-ghost" @click="editing = true"><Icon name="pencil" />Edit</button>
            <button v-else type="button" class="btn btn-solid" :disabled="saving" @click="finish"><Icon name="check" />Done editing</button>
        </template>
        <Menu width="200px"
            ><template #trigger="{ toggle }"
                ><button type="button" class="btn btn-ghost" @click.stop="toggle">
                    <Icon name="download" />Download<Icon name="chevron-down" :size="14" /></button></template
            ><a
                v-for="(label, format) in { pdf: 'PDF', word: 'Word', excel: 'Excel' }"
                :key="format"
                :href="route('itineraries.download', [version.id, format])"
                class="item"
                download
                ><Icon name="file-text" />{{ label }}</a
            >
            <p v-if="isDirty" class="hint px-3 pt-1 pb-2">Files show the last saved plan.</p></Menu
        >
        <Menu v-if="mayEdit" width="250px"
            ><button v-if="lead" type="button" class="item" @click="openPlans"><Icon name="route" />Start from another plan</button
            ><button type="button" class="item" @click="openCopy"><Icon name="copy" />Save as a reusable copy</button
            ><button v-if="template && mayEditMaster" type="button" class="item" @click="saveMaster">
                <Icon name="crown" />Save into the master</button
            ><template v-if="versions.every((v) => !v.sent_at)"
                ><hr />
                <button type="button" class="item danger" @click="remove"><Icon name="trash" />Remove</button></template
            ></Menu
        >
        <button v-if="mayEdit && lead" type="button" class="btn btn-cta" :disabled="saving" @click="send">
            <Icon name="send" />{{ version.sent_at && !isDirty ? 'Send again' : 'Send' }}
        </button>
    </PageHead>

    <p v-if="version.status === 'approved'" class="mb-4 flex items-center gap-2 rounded-2xl bg-g100 px-4 py-3 text-[13px] text-brand">
        <Icon name="circle-check" /><span
            ><b>{{ version.approved_by || lead?.name }} approved this plan</b> on {{ dateTime(version.approved_at) }}.<Link
                v-if="lead && can('leads')"
                :href="route('leads.show', { lead: lead.id, tab: 'bookings' })"
                class="link ml-1"
                >Confirm the booking</Link
            ></span
        >
    </p>
    <p v-if="version.change_request" class="mb-4 flex items-center gap-2 rounded-2xl bg-amber-bg px-4 py-3 text-[13px] text-amber">
        <Icon name="message" /><span
            ><b>{{ lead?.name }} asked for a change:</b> {{ version.change_request }}</span
        >
    </p>
    <p v-if="!isNewest" class="mb-4 flex items-center gap-2 rounded-2xl bg-blue-bg px-4 py-3 text-[13px] text-blue">
        <Icon name="info-circle" /><span
            >You are reading an older version.
            <Link :href="route('itineraries.show', versions[0].id)" class="underline">Open version {{ versions[0].number }}</Link></span
        >
    </p>

    <div v-if="editing" class="card mb-4">
        <div class="flex flex-wrap items-center gap-2">
            <button
                v-for="[key, icon, label] in [
                    ['trip', 'map-pin', 'Trip details'],
                    ['price', 'currency-rupee', 'Price'],
                ]"
                :key="key"
                type="button"
                class="chip"
                :class="{ on: panel === key }"
                :aria-expanded="panel === key"
                @click="openPanel(key)"
            >
                <Icon :name="icon" :size="14" />{{ label }}</button
            ><span class="hint">Press any text on the paper to change it. Enter adds a line, Backspace on an empty line removes it.</span>
        </div>
        <div v-if="panel === 'trip'" class="mt-4 border-t border-line pt-4"><TripDetails :model-value="draft" /></div>
        <div v-if="panel === 'price'" class="mt-4 border-t border-line pt-4">
            <PricePanel :model-value="draft" :prices="prices" :nights="nights" />
        </div>
        <p v-for="(error, key) in errors" :key="key" class="error">{{ error }}</p>
    </div>

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_300px]" :class="isDirty && 'pb-20'">
        <Paper
            :doc="doc"
            :look="look"
            :content="editing ? draft.content : null"
            :busy-photo="busy"
            @photo="upload"
            @library="choose"
            @price="panel = 'price'"
        />
        <aside class="flex flex-col gap-4">
            <section class="card">
                <h2 class="h3 mb-1">{{ version.sent_at ? 'Sent' : 'Not sent yet' }}</h2>
                <template v-if="version.sent_at"
                    ><ul class="rows text-[12.5px]">
                        <li>
                            <span>Sent on {{ channelNames[version.sent_via]?.label }}</span
                            ><span class="text-ink3">{{ dateTime(version.sent_at) }}</span>
                        </li>
                        <li>
                            <span>Opened</span
                            ><b>{{ version.views ? `${plural(version.views, 'time')}, first ${ago(version.viewed_at)}` : 'Not yet' }}</b>
                        </li>
                        <li v-if="version.valid_until">
                            <span>Price valid until</span><b :class="version.is_expired && 'text-red'">{{ date(version.valid_until) }}</b>
                        </li>
                    </ul>
                    <div class="mt-3 flex gap-2">
                        <CopyButton :text="version.page" class="btn btn-ghost btn-sm flex-1" message="The traveller's link is copied."
                            >Their link</CopyButton
                        ><a :href="version.page" target="_blank" rel="noopener" class="btn btn-ghost btn-sm flex-1"
                            ><Icon name="external-link" :size="14" />Open</a
                        >
                    </div></template
                >
                <template v-else
                    ><p class="hint">
                        {{
                            blockers.length
                                ? 'Before you can send it:'
                                : unknown.length
                                  ? 'You can send it now.'
                                  : 'Everything it needs is filled in.'
                        }}
                    </p>
                    <ul class="mt-1 text-[12.5px] text-amber">
                        <li v-for="b in blockers" :key="b" class="flex gap-1.5">
                            <Icon name="alert-triangle" :size="14" class="mt-0.5 shrink-0" />{{ b }}
                        </li>
                    </ul></template
                >
                <p v-if="unknown.length && mayEdit" class="hint mt-2">
                    Not known yet: {{ unknown.join(', ') }}. Your traveller reads plain words there, such as “To be decided”.
                </p>
            </section>
            <section v-if="lead" class="card">
                <h2 class="h3 mb-2">This copy is for</h2>
                <p class="font-semibold">{{ lead.name }}</p>
                <p class="hint">{{ [lead.ref, lead.phone, lead.email].filter(Boolean).join(', ') }}</p>
                <p class="mt-2 text-[12.5px] text-ink2">
                    {{
                        [
                            people(lead.adults, lead.children),
                            lead.travel_date ? date(lead.travel_date) : 'No date yet',
                            lead.hotel_category,
                            lead.budget ? `${money(lead.budget)} each` : null,
                        ]
                            .filter(Boolean)
                            .join(', ')
                    }}
                </p>
            </section>
            <section class="card">
                <h2 class="h3 mb-2">Length</h2>
                <p class="mb-2 text-[13px]">
                    <b>{{ nights }} nights / {{ nights + 1 }} days</b>
                </p>
                <div v-if="mayEdit" class="flex gap-2">
                    <button type="button" class="btn btn-ghost btn-sm flex-1" @click="changeDays(draft.content, 1)">
                        <Icon name="plus" :size="14" />Add a day</button
                    ><button
                        type="button"
                        class="btn btn-ghost btn-sm flex-1"
                        :disabled="nights === 0"
                        @click="changeDays(draft.content, -1)"
                    >
                        <Icon name="minus" :size="14" />Remove a day
                    </button>
                </div>
                <p v-if="pricedNights !== null && pricedNights !== nights" class="mt-2 text-[12.5px] text-amber">
                    The price is for {{ plural(pricedNights, 'night') }}. Check it before you send.
                </p>
            </section>
            <section class="card">
                <Field v-slot="{ id }" label="Currency" hint="The amount is not converted."
                    ><select :id="id" v-model="draft.currency" class="input input-sm" :disabled="!mayEdit">
                        <option v-for="c in desk.currencies" :key="c">{{ c }}</option>
                    </select></Field
                >
            </section>
            <LookPanel v-model:options="draft.options" :desk="desk" :disabled="!mayEdit" with-fields />
            <section v-if="versions.length > 1" class="card">
                <h2 class="h3 mb-1">Versions</h2>
                <ul class="rows text-[12.5px]">
                    <li v-for="v in versions" :key="v.id">
                        <span
                            ><Link
                                :href="route('itineraries.show', v.id)"
                                class="font-medium hover:text-brand"
                                :class="v.id === version.id && 'text-brand'"
                                >Version {{ v.number }}</Link
                            ><span class="hint block"
                                >{{ v.sent_at ? `sent ${ago(v.sent_at)}` : `changed ${ago(v.updated_at)}`
                                }}{{ v.total ? `, ${money(v.total, v.currency)}` : '' }}</span
                            ></span
                        ><span class="badge" :class="`tone-${versionStatus[v.status].tone}`">{{ versionStatus[v.status].label }}</span>
                    </li>
                </ul>
            </section>
        </aside>
    </div>

    <Transition name="fade"
        ><div v-if="isDirty" class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-card/95 px-4 py-3 shadow-lg backdrop-blur">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center gap-3">
                <p class="mr-auto text-[13px]">
                    <b>You have changes that are not saved.</b
                    ><span v-if="!version.is_editable" class="hint block"
                        >This version was sent, so saving makes a new one. The traveller keeps the old one until you send it.</span
                    >
                </p>
                <button type="button" class="btn btn-ghost" @click="discard">Drop them</button
                ><button type="button" class="btn btn-solid" :disabled="saving" @click="save()">
                    <Icon name="check" />{{ version.is_editable ? 'Save' : 'Save a new version' }}
                </button>
            </div>
        </div></Transition
    >

    <SendBox
        v-if="lead"
        v-model:open="box.send"
        :version="version"
        :lead="lead"
        :channels="channels"
        :message="message"
        :blockers="blockers"
        :loss="loss"
    />
    <PhotoLibrary v-model:open="library" :photos="photos" @pick="pick" />
    <Modal v-model:open="box.chat" title="What they asked for" :sub="lead?.name"
        ><p v-if="lead.summary" class="text-[13.5px] whitespace-pre-line">{{ lead.summary }}</p>
        <div v-if="lead.requests" class="panel mt-3 text-[13px]">
            <b>Special requests</b>
            <p>{{ lead.requests }}</p>
        </div>
        <Link v-if="lead.conversation_id && can('inbox')" :href="route('inbox', { c: lead.conversation_id })" class="btn btn-ghost mt-4"
            ><Icon name="messages" />Open the chat</Link
        ></Modal
    >
    <Modal v-model:open="box.copy" title="Save as a reusable copy" sub="It goes under Saved copies, ready for the next traveller.">
        <form id="save-copy" class="flex flex-col gap-4" @submit.prevent="saveCopy">
            <Field v-slot="{ id }" label="Name" :error="copyErrors.nickname"
                ><input :id="id" v-model="copy.nickname" class="input" maxlength="120" /></Field
            ><Field label="Group" optional :error="copyErrors.category"
                ><div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="c in desk.categories"
                        :key="c"
                        type="button"
                        class="chip"
                        :class="{ on: copy.category === c }"
                        @click="copy.category = copy.category === c ? '' : c"
                    >
                        {{ c }}</button><input
                        v-model="copy.category"
                        class="input input-sm !w-36"
                        maxlength="40"
                        placeholder="Or a new one"
                        aria-label="New group"
                    /></div></Field
            ><Toggle v-model="copy.is_favourite" label="Keep at the top" text="Favourites are listed first." /><Toggle
                v-if="lead"
                v-model="copy.for_lead"
                :label="`Mark it as made for ${lead.name}`"
            />
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="box.copy = false">Cancel</button
            ><button form="save-copy" class="btn btn-cta">Save the copy</button></template
        >
    </Modal>
    <Modal
        v-model:open="box.plans"
        title="Start from another plan"
        sub="You get a second itinerary for the same traveller. This one stays."
        width="560px"
        ><input v-model="query" type="search" class="input" placeholder="Search plans" aria-label="Search plans" />
        <ul class="scroll-thin mt-3 flex max-h-96 flex-col gap-1.5 overflow-y-auto">
            <li v-for="p in plans" :key="p.id">
                <button
                    type="button"
                    class="flex w-full items-center gap-3 rounded-xl border border-line px-3.5 py-2.5 text-left hover:bg-soft"
                    @click="usePlan(p.id)"
                >
                    <Icon name="route" class="text-g500" /><span class="flex-1 text-[13px]"
                        ><b class="block">{{ p.nickname || p.name }}</b
                        ><span class="hint"
                            >{{ p.destination }}, {{ plural(p.nights, 'night') }}{{ p.hotel_category ? `, ${p.hotel_category}` : '' }}</span
                        ></span
                    ><span v-if="p.kind === 'copy'" class="badge tone-gray">Saved copy</span>
                </button>
            </li>
            <li v-if="!plans.length" class="hint py-6 text-center">Nothing found.</li>
        </ul></Modal
    >
</template>
