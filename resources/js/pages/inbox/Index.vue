<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import ConfirmBooking from '@/components/bookings/ConfirmBooking.vue';
import ScheduleCall from '@/components/calls/ScheduleCall.vue';
import Composer from '@/components/chat/Composer.vue';
import Thread from '@/components/chat/Thread.vue';
import PaperForm from '@/components/documents/PaperForm.vue';
import ChatRow from '@/components/inbox/ChatRow.vue';
import LeadPanel from '@/components/inbox/LeadPanel.vue';
import TransferBox from '@/components/leads/TransferBox.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Bar from '@/components/ui/Bar.vue';
import ChannelBadge from '@/components/ui/ChannelBadge.vue';
import DateRange from '@/components/ui/DateRange.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { dateTime, minutes, money, plural, shortDate, shortMoney } from '@/lib/format';
import { getJson } from '@/lib/http';
import { setQuery } from '@/lib/query';
import { channels as words } from '@/lib/words';

const props = defineProps({
    range: Object,
    filters: Object,
    picked: Boolean,
    hasMore: Boolean,
    chats: Array,
    open: Object,
    channels: Array,
    unread: Number,
    options: Object,
    templates: Array,
    stamp: String,
    report: Array,
});
const LIVE = ['chats', 'open', 'channels', 'unread', 'stamp', 'counts', 'picked', 'hasMore'];
const box = reactive({
    paper: false,
    filters: false,
    auto: false,
    report: false,
    play: false,
    transfer: false,
    confirm: false,
    call: false,
});
const composer = ref(null);
const mayWrite = computed(() => can('inbox', MAKE));
const sandbox = computed(() => usePage().props.app.sandboxTools);
const liveChannels = computed(() => props.channels.filter((c) => c.can_send && c.status === 'connected'));
const liveAuto = computed(() => liveChannels.value.filter((c) => c.auto && c.chat_mode === 'production').length);
function describeChannel(c) {
    if (c.status === 'error') return 'Check the connection in Settings';
    if (!c.can_send) return c.status === 'disconnected' ? 'Disconnected' : 'Unavailable on this plan';
    if (c.chat_mode === 'skip') return 'AI is switched off';
    if (c.status === 'sandbox') return 'Testing channel · simulated delivery';
    if (c.chat_mode !== 'production') return 'Live channel · built-in drafts only';
    return c.auto ? 'Live channel · automatic replies enabled' : 'Live channel · drafts only';
}
const channel = computed(() => props.channels.find((c) => c.key === props.open?.channel));

/* The list and the open chat */
const go = (id) => setQuery({ c: id }, { only: LIVE, preserveState: true });
const back = () => setQuery({ c: null }, { only: LIVE, preserveState: true });
const pick = (key) => setQuery({ channel: key, c: null });
const show = (key) => setQuery({ show: props.filters.show === key ? null : key, c: null });
const active = computed(
    () =>
        ['status', 'destination', 'agent'].filter((key) => props.filters[key]).length +
        (props.filters.show && props.filters.show !== 'unread' ? 1 : 0),
);
const extra = useForm({ show: '', status: '', destination: '', agent: '' });
watch(
    () => box.filters,
    (isOpen) =>
        isOpen &&
        Object.assign(extra, {
            show: props.filters.show ?? '',
            status: props.filters.status ?? '',
            destination: props.filters.destination ?? '',
            agent: props.filters.agent ?? '',
        }),
);
const applyFilters = () => ((box.filters = false), setQuery({ ...extra.data(), c: null }));
const clear = () => ((box.filters = false), router.visit(route('inbox')));

/* New messages arrive on their own while the page is in view */
let timer = null;
async function look() {
    if (document.visibilityState !== 'visible') return;
    try {
        const { stamp } = await getJson(route('inbox.poll'));
        if (stamp !== props.stamp) router.reload({ only: LIVE });
    } catch {
        /* Try again on the next round. */
    }
}
onMounted(() => (timer = setInterval(look, 8000)));
onBeforeUnmount(() => clearInterval(timer));

/* What can be done with the open chat */
const update = (data) => router.patch(route('inbox.update', props.open.id), data, { preserveScroll: true, only: [...LIVE, 'flash'] });
function act(action, data = {}) {
    router.post(
        route('inbox.action', props.open.id),
        { action, ...data },
        { preserveScroll: true, onSuccess: (page) => page.props.flash.data?.text && composer.value?.fill(page.props.flash.data.text) },
    );
}
const draft = reactive({ body: '' });
watch(
    () => props.open?.draft,
    (d) => (draft.body = d?.body ?? ''),
    { immediate: true },
);
const approve = () => router.post(route('inbox.draft.approve', props.open.draft.id), { body: draft.body }, { preserveScroll: true });
const discard = () => router.delete(route('inbox.draft.discard', props.open.draft.id), { preserveScroll: true });
const modes = { auto: ['AI answers by itself', 'sparkles'], draft: ['AI writes a draft', 'edit'], off: ['AI is off', 'player-pause'] };
const pay = () => (props.open.lead.trip ? act('payment') : (box.confirm = true));
const missing = computed(() => props.open?.lead?.missing ?? []);
const kept = ref(null);
const keep = ({ message, file }) => ((kept.value = { message_id: message.id, index: file.index, name: file.name }), (box.paper = true));

/* Channel switches and report */
const setAuto = (key, on) => router.patch(route('inbox.channel', key), { auto: on }, { preserveScroll: true });
const openReport = () => ((box.report = true), router.reload({ only: ['report'] }));
const mostLeads = computed(() => Math.max(1, ...(props.report ?? []).map((r) => r.leads)));

/* Stands in for the traveller while no real account is connected */
const play = useForm({ conversation_id: null, channel: 'whatsapp', address: '', name: '', body: '' });
const openPlay = (id = null) => (play.reset(), play.clearErrors(), (play.conversation_id = id), (box.play = true));
const sendPlay = () => play.post(route('sandbox.message'), { preserveScroll: true, onSuccess: () => (box.play = false) });
const seen = () => router.post(route('sandbox.read'), { conversation_id: props.open.id }, { preserveScroll: true });
</script>

<template>
    <Head title="All Inbox" />
    <header class="mb-4 flex flex-wrap items-center gap-2.5" :class="picked && 'max-lg:hidden'">
        <h1 class="title mr-auto">All Channels Inbox</h1>
        <DateRange :range="range" :options="{ all: 'All time', day: 'Today', week: 'Week', month: 'Month' }" />
        <button type="button" class="btn btn-ghost btn-sm" @click="box.auto = true">
            <Icon name="sparkles" :size="15" />{{
                liveChannels.length ? `Auto reply ${liveAuto}/${liveChannels.length} live` : 'No live channels'
            }}
        </button>
        <button type="button" class="btn btn-ghost btn-icon" aria-label="Channel report" title="Channel report" @click="openReport">
            <Icon name="chart-bar" :size="17" />
        </button>
        <button v-if="sandbox && mayWrite" type="button" class="btn btn-soft btn-sm" @click="openPlay()">
            <Icon name="message-plus" :size="15" />Try a message
        </button>
    </header>

    <div class="mb-3 flex flex-wrap items-center gap-2 rounded-2xl bg-card p-2 shadow-sm" :class="picked && 'max-lg:hidden'">
        <div class="scroll-thin flex max-w-full gap-1 overflow-x-auto" role="tablist" aria-label="Channels">
            <button
                type="button"
                role="tab"
                class="tab-pill"
                :class="{ on: !filters.channel }"
                :aria-selected="!filters.channel"
                @click="pick(null)"
            >
                <Icon name="inbox" :size="16" />All<span v-if="unread" class="tab-count">{{ unread }}</span>
            </button>
            <button
                v-for="c in channels"
                :key="c.key"
                type="button"
                role="tab"
                class="tab-pill"
                :class="{ on: filters.channel === c.key }"
                :aria-selected="filters.channel === c.key"
                @click="pick(c.key)"
            >
                <Icon :name="words[c.key].icon" :size="16" />{{ c.label }}<span v-if="c.unread" class="tab-count">{{ c.unread }}</span>
            </button>
        </div>
        <span class="mx-1 hidden h-6 w-px bg-line md:block" />
        <button type="button" class="chip" :class="{ on: filters.show === 'unread' }" @click="show('unread')">
            <Icon name="message" :size="14" />Unread
        </button>
        <button type="button" class="chip" :class="{ on: active }" @click="box.filters = true">
            <Icon name="adjustments" :size="14" />Filters<b v-if="active">{{ active }}</b>
        </button>
        <SearchBox
            class="min-w-[150px] flex-1"
            placeholder="Search people and messages"
            :value="filters.q ?? ''"
            @search="(q) => setQuery({ q: q || null, c: null })"
        />
    </div>

    <div
        class="grid items-stretch gap-3 lg:h-[calc(100dvh-236px)] lg:min-h-[520px] lg:grid-cols-[300px_minmax(0,1fr)] xl:grid-cols-[312px_minmax(0,1fr)_272px]"
    >
        <section class="card card-flush scroll-thin !overflow-y-auto" :class="picked && 'max-lg:hidden'" aria-label="Conversations">
            <ChatRow v-for="chat in chats" :key="chat.id" :chat="chat" :active="open?.id === chat.id" @open="go" />
            <Empty
                v-if="!chats.length"
                icon="inbox"
                title="Nothing here"
                :text="
                    active || filters.q || filters.channel || filters.show
                        ? 'No conversation matches this filter.'
                        : 'Messages from every channel you connect appear here.'
                "
                ><button
                    v-if="active || filters.q || filters.channel || filters.show"
                    type="button"
                    class="btn btn-ghost btn-sm"
                    @click="clear"
                >
                    Show everything
                </button></Empty
            >
            <button
                v-if="hasMore"
                type="button"
                class="link w-full py-3 text-center text-[12.5px]"
                @click="setQuery({ take: chats.length + 40 }, { preserveState: true, preserveScroll: true, only: ['chats', 'hasMore'] })"
            >
                Show more
            </button>
        </section>

        <section
            v-if="open"
            class="card card-flush flex min-h-0 flex-col max-lg:h-[calc(100dvh-150px)]"
            :class="!picked && 'max-lg:hidden'"
            aria-label="Conversation"
        >
            <header class="@container flex items-center gap-3 border-b border-line px-4 py-3">
                <button type="button" class="btn btn-plain btn-icon lg:hidden" aria-label="Back to the list" @click="back">
                    <Icon name="chevron-left" />
                </button>
                <Avatar :name="open.name ?? '?'" :size="42" />
                <div class="min-w-0 flex-1">
                    <p class="flex items-center gap-2 font-semibold">
                        <span class="truncate">{{ open.name }}</span><ChannelBadge
                            :channel="open.channel"
                            icon-only
                            class="!size-5 [&_svg]:size-3"
                        />
                    </p>
                    <p class="hint flex flex-wrap items-center gap-x-2">
                        <span class="truncate">{{ open.channel === 'whatsapp' ? `+${open.address}` : open.address }}</span><StatusBadge
                            v-if="open.lead"
                            :value="open.lead.status"
                        /><Link v-if="open.trip" :href="route('bookings.show', open.trip.id)" class="link">{{ open.trip.title }}</Link>
                    </p>
                </div>
                <Menu v-if="open.kind !== 'supplier' && mayWrite" width="230px"
                    ><template #trigger="{ toggle }"
                        ><button
                            type="button"
                            class="btn btn-ghost btn-sm @max-lg:!px-2.5"
                            :title="modes[open.ai_mode][0]"
                            @click.stop="toggle"
                        >
                            <Icon :name="modes[open.ai_mode][1]" :size="15" /><span class="@max-lg:hidden">{{
                                modes[open.ai_mode][0]
                            }}</span>
                        </button></template
                    ><template #default="{ close }"
                        ><button
                            v-for="(mode, key) in modes"
                            :key="key"
                            type="button"
                            class="item"
                            :class="{ on: open.ai_mode === key }"
                            @click="(update({ ai_mode: key }), close())"
                        >
                            <Icon :name="mode[1]" />{{ mode[0] }}
                        </button></template
                    ></Menu
                >
                <button
                    v-if="mayWrite"
                    type="button"
                    class="btn btn-ghost btn-icon max-sm:hidden"
                    :aria-label="open.starred ? 'Remove the star' : 'Star this chat'"
                    :aria-pressed="open.starred"
                    @click="update({ is_starred: !open.starred })"
                >
                    <Icon name="star" :size="16" :class="open.starred && 'text-amber'" />
                </button>
                <Menu width="220px"
                    ><template #default="{ close }">
                        <Link v-if="open.lead" class="item" :href="route('leads.show', open.lead.id)"
                            ><Icon name="user" />Open the lead</Link
                        >
                        <template v-if="mayWrite">
                            <button type="button" class="item sm:hidden" @click="(update({ is_starred: !open.starred }), close())">
                                <Icon name="star" />{{ open.starred ? 'Remove the star' : 'Star this chat' }}
                            </button>
                            <button type="button" class="item" @click="(update({ unread: true }), close())">
                                <Icon name="message" />Mark as unread
                            </button>
                            <button v-if="open.lead && !open.needs_human" type="button" class="item" @click="(act('human'), close())">
                                <Icon name="headset" />Needs a person
                            </button>
                            <template v-if="sandbox"
                                ><hr />
                                <button type="button" class="item" @click="(openPlay(open.id), close())">
                                    <Icon name="message-plus" />Answer as {{ open.name?.split(' ')[0] }}</button
                                ><button type="button" class="item" @click="(seen(), close())">
                                    <Icon name="eye" />Mark ours as read
                                </button></template
                            >
                        </template>
                    </template></Menu
                >
            </header>
            <p v-if="open.needs_human" class="flex flex-wrap items-center gap-2 bg-red-bg px-4 py-2 text-[12.5px] text-red">
                <Icon name="headset" :size="16" /><span class="flex-1"><b>Needs a person.</b> {{ open.needs_human_reason }}</span
                ><button v-if="mayWrite" type="button" class="font-semibold underline" @click="act('resolved')">Solved</button>
            </p>
            <p v-if="!channel?.can_send" class="bg-amber-bg px-4 py-2 text-[12.5px] text-amber">
                {{ channel?.label }} is not connected, so you can read but not answer.
                <Link v-if="can('settings', CHECK)" :href="route('settings.show', { tab: 'connections' })" class="font-semibold underline"
                    >Connect it</Link
                >
            </p>
            <Thread
                :key="open.id"
                :messages="open.messages"
                :name="open.name"
                :keeps="Boolean(open.papers?.travellers.length)"
                class="flex-1 bg-soft px-4 py-4"
                @keep="keep"
                ><template v-if="open.messages.length >= 80" #top
                    ><button
                        type="button"
                        class="link mx-auto text-[12.5px]"
                        @click="
                            setQuery({ messages: open.messages.length + 80 }, { only: ['open'], preserveState: true, preserveScroll: true })
                        "
                    >
                        Show older messages
                    </button></template
                ></Thread
            >
            <div v-if="open.draft && mayWrite" class="mx-3 mb-2 rounded-2xl bg-purple-bg p-3">
                <p class="mb-1.5 flex items-center gap-1.5 text-[12px] font-semibold text-purple">
                    <Icon name="sparkles" :size="14" />AI wrote this for you to check<span v-if="open.draft.reason" class="font-normal"
                        >. {{ open.draft.reason }}</span
                    >
                </p>
                <textarea
                    v-model="draft.body"
                    class="[field-sizing:content] w-full resize-none rounded-xl bg-card px-3 py-2 text-[13px] outline-none focus:ring-2 focus:ring-purple/30"
                    rows="2"
                    aria-label="The draft"
                />
                <div class="mt-2 flex justify-end gap-1.5">
                    <button type="button" class="btn btn-plain btn-sm" @click="discard">Throw away</button
                    ><button type="button" class="btn btn-solid btn-sm" @click="approve"><Icon name="send" :size="14" />Send it</button>
                </div>
            </div>
            <div v-if="mayWrite && channel?.can_send" class="border-t border-line p-3">
                <Composer ref="composer" :conversation="open" :templates="templates" :only="[...LIVE, 'flash']" />
            </div>
        </section>
        <section v-else class="card hidden items-center justify-center lg:flex">
            <Empty icon="message" title="Choose a conversation" />
        </section>

        <aside v-if="open?.lead" class="scroll-thin flex flex-col gap-3 overflow-y-auto max-xl:hidden" aria-label="About this traveller">
            <LeadPanel :chat="open" @transfer="box.transfer = true" />
        </aside>
        <aside v-else-if="open?.trip" class="max-xl:hidden">
            <section class="card !p-4.5">
                <h3 class="text-[13.5px] font-semibold">About this trip</h3>
                <p class="mt-2 text-[13px] font-medium">{{ open.trip.title }}</p>
                <p class="hint">
                    {{ open.trip.ref }}, starts {{ shortDate(open.trip.starts_on) }}, {{ plural(open.trip.people, 'traveller') }}
                </p>
                <p class="hint mt-2">Suppliers never become leads and AI never answers them.</p>
                <Link :href="route('bookings.show', open.trip.id)" class="btn btn-ghost btn-sm mt-3 w-full justify-center"
                    >Open the booking</Link
                >
            </section>
        </aside>
    </div>

    <div v-if="open?.lead" class="mt-3 grid items-start gap-3 md:grid-cols-2 xl:grid-cols-3" :class="!picked && 'max-lg:hidden'">
        <div class="contents xl:hidden">
            <div class="flex flex-col gap-3 md:col-span-2 md:grid md:grid-cols-2">
                <LeadPanel :chat="open" @transfer="box.transfer = true" />
            </div>
        </div>
        <section class="card !p-4.5">
            <h3 class="mb-2 text-[13.5px] font-semibold">Where they came from</h3>
            <p class="flex items-center gap-2.5">
                <ChannelBadge :channel="open.lead.channel" /><span class="text-[13px] font-medium">{{ open.lead.source }}</span>
            </p>
            <dl class="mt-3 flex flex-col gap-1.5 border-t border-line pt-3 text-[12.5px]">
                <div class="flex justify-between">
                    <dt class="text-ink3">First enquiry</dt>
                    <dd class="font-medium">{{ dateTime(open.lead.created_at) }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-ink3">First reply</dt>
                    <dd class="font-medium">
                        {{ open.lead.first_reply_minutes === null ? 'Not yet' : `after ${minutes(open.lead.first_reply_minutes)}` }}
                    </dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-ink3">Handle</dt>
                    <dd class="truncate font-medium">{{ open.lead.handle || open.lead.phone || open.lead.email }}</dd>
                </div>
            </dl>
            <button type="button" class="btn btn-ghost btn-sm mt-3 w-full justify-center" @click="openReport">
                <Icon name="chart-bar" :size="14" />How this channel does
            </button>
        </section>
        <section v-if="mayWrite" class="card !p-4.5">
            <h3 class="mb-2 text-[13.5px] font-semibold">What to do next</h3>
            <div class="flex flex-col gap-0.5">
                <Link v-if="!missing.length" :href="route('leads.show', { lead: open.lead.id, tab: 'itineraries' })" class="do"
                    ><Icon name="send" :size="17" />Send an itinerary</Link
                >
                <button
                    v-else
                    type="button"
                    class="do"
                    @click="
                        composer?.fill(
                            `Hi ${open.lead.name.split(' ')[0]}, to make your plan I still need: ${missing.join(', ').toLowerCase()}. Can you tell me?`,
                        )
                    "
                >
                    <Icon name="help-circle" :size="17" /><span
                        >Ask for what is missing<span class="hint block"
                            >An itinerary needs {{ missing.join(', ').toLowerCase() }}.</span
                        ></span
                    >
                </button>
                <button type="button" class="do" @click="act('discount')">
                    <Icon name="discount" :size="17" />Offer 5% off for booking early
                </button>
                <button type="button" class="do" @click="act('slots')">
                    <Icon name="calendar-event" :size="17" />Offer three free call times
                </button>
                <button v-if="can('calls', MAKE)" type="button" class="do" @click="box.call = true">
                    <Icon name="phone-call" :size="17" />Plan a call
                </button>
                <button type="button" class="do" @click="pay">
                    <Icon name="link" :size="17" />{{ open.lead.trip ? 'Send the payment link' : 'They said yes, take the advance' }}
                </button>
            </div>
        </section>
        <section class="card !p-4.5">
            <h3 class="mb-3 text-[13.5px] font-semibold">What happened so far</h3>
            <ol class="border-l-2 border-line pl-4">
                <li v-for="event in open.events" :key="event.id" class="relative pb-3 last:pb-0">
                    <span
                        class="absolute top-1 -left-[23px] size-3 rounded-full ring-4 ring-card"
                        :class="event.agreed ? 'bg-g600' : 'bg-g300'"
                    />
                    <p class="text-[12.5px] font-medium">{{ event.title }}</p>
                    <p class="hint">{{ dateTime(event.at) }}</p>
                </li>
            </ol>
            <Link :href="route('leads.show', { lead: open.lead.id, tab: 'timeline' })" class="link mt-3 inline-block text-[12.5px]"
                >The whole timeline</Link
            >
        </section>
    </div>

    <PaperForm
        v-if="open?.papers"
        v-model:open="box.paper"
        :trip="open.papers.trip"
        :travellers="open.papers.travellers"
        :types="open.papers.types"
        :sent="kept"
    />
    <TransferBox v-if="open?.lead" v-model:open="box.transfer" :lead="open.lead" :team="open.options.team" />
    <ConfirmBooking v-if="open?.proposal" v-model:open="box.confirm" :lead="open.lead" :proposal="open.proposal" />
    <ScheduleCall v-if="open?.lead" v-model:open="box.call" :lead="open.lead" :team="open.options.team" :aims="open.options.aims" />

    <Modal v-model:open="box.filters" title="Filter the inbox" width="440px">
        <form id="inbox-filters" class="flex flex-col gap-4" @submit.prevent="applyFilters">
            <Field label="Show"
                ><div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="[key, label] in [
                            ['', 'Everything'],
                            ['mine', 'My leads'],
                            ['human', 'Needs a person'],
                            ['starred', 'Starred'],
                            ['calls', 'Had a call'],
                            ['suppliers', 'Suppliers'],
                        ]"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: extra.show === key }"
                        @click="extra.show = key"
                    >
                        {{ label }}
                    </button>
                </div></Field
            >
            <Field label="Where the lead is"
                ><div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="[key, label] in [
                            ['', 'Any'],
                            ['open', 'New'],
                            ['quoted', 'Quoted'],
                            ['booked', 'Booked'],
                            ['lost', 'Lost'],
                        ]"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: extra.status === key }"
                        @click="extra.status = key"
                    >
                        {{ label }}
                    </button>
                </div></Field
            >
            <Field v-slot="{ id }" label="Destination"
                ><select :id="id" v-model="extra.destination" class="input">
                    <option value="">Any</option>
                    <option v-for="d in options.destinations" :key="d">{{ d }}</option>
                </select></Field
            >
            <Field v-slot="{ id }" label="Looked after by"
                ><select :id="id" v-model="extra.agent" class="input">
                    <option value="">Anyone</option>
                    <option value="none">Nobody yet</option>
                    <option v-for="a in options.agents" :key="a.id" :value="String(a.id)">{{ a.name }}</option>
                </select></Field
            >
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="clear">Clear</button
            ><button form="inbox-filters" class="btn btn-cta">Show</button></template
        >
    </Modal>

    <Modal
        v-model:open="box.auto"
        title="Automatic replies"
        sub="Live automatic replies require a connected channel and production AI. Testing channels simulate delivery."
        width="480px"
    >
        <ul class="rows">
            <li v-for="c in channels" :key="c.key">
                <span class="flex items-center gap-3"
                    ><ChannelBadge :channel="c.key" icon-only class="!size-9" /><span
                        ><span class="block font-semibold">{{ c.label }}</span
                        ><span class="hint">{{ describeChannel(c) }}</span></span
                    ></span
                ><Toggle
                    :model-value="
                        c.can_send && c.chat_mode !== 'skip' && (c.status === 'sandbox' || c.chat_mode === 'production') && c.auto
                    "
                    :label="`Automatic replies on ${c.label}`"
                    bare
                    :disabled="
                        !can('inbox', CHECK) ||
                        !c.can_send ||
                        c.chat_mode === 'skip' ||
                        (c.status !== 'sandbox' && c.chat_mode !== 'production')
                    "
                    @update:model-value="(on) => setAuto(c.key, on)"
                />
            </li>
        </ul>
        <p class="hint mt-3">Phone calls are never answered automatically. You can also change one chat with the button on top of it.</p>
    </Modal>

    <Modal v-model:open="box.report" title="How each channel does" sub="Counted from your leads and chats." width="620px">
        <p v-if="!report" class="hint py-8 text-center">Counting…</p>
        <ul v-else class="flex flex-col gap-3">
            <li
                v-for="r in report"
                :key="r.channel"
                class="grid grid-cols-[36px_minmax(0,1fr)_repeat(3,auto)] items-center gap-x-4 border-b border-line pb-3 last:border-0"
            >
                <ChannelBadge :channel="r.channel" icon-only class="!size-9" />
                <div>
                    <p class="text-[13px] font-semibold">{{ words[r.channel].label }}</p>
                    <p class="hint mb-1.5">{{ plural(r.chats, 'chat') }}{{ r.unread ? `, ${r.unread} unread` : '' }}</p>
                    <Bar :value="(r.leads / mostLeads) * 100" :height="5" :label="`${r.leads} leads`" />
                </div>
                <p class="text-right">
                    <b class="num block">{{ r.leads }}</b><span class="hint">leads</span>
                </p>
                <p class="text-right">
                    <b class="num block">{{ r.won }}</b><span class="hint">booked</span>
                </p>
                <p class="w-16 text-right" :title="money(r.revenue)">
                    <b class="num block">{{ shortMoney(r.revenue) }}</b><span class="hint"
                        >{{ r.leads ? Math.round((r.won / r.leads) * 100) : 0 }}% book</span
                    >
                </p>
            </li>
        </ul>
    </Modal>

    <Modal
        v-model:open="box.play"
        :title="play.conversation_id ? `Answer as ${open?.name}` : 'Try a message from a traveller'"
        sub="Nothing leaves TravelSetu. This is how a real message would come in."
        width="460px"
    >
        <form id="play-form" class="flex flex-col gap-4" @submit.prevent="sendPlay">
            <template v-if="!play.conversation_id">
                <Field label="Channel"
                    ><div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="c in channels"
                            :key="c.key"
                            type="button"
                            class="chip"
                            :class="{ on: play.channel === c.key }"
                            @click="play.channel = c.key"
                        >
                            <Icon :name="words[c.key].icon" :size="14" />{{ c.label }}
                        </button>
                    </div></Field
                >
                <Field v-slot="{ id }" label="Their name" optional
                    ><input :id="id" v-model="play.name" class="input" placeholder="Asha Rao"
                /></Field>
                <Field
                    v-slot="{ id }"
                    :label="play.channel === 'email' ? 'Their email' : play.channel === 'whatsapp' ? 'Their phone' : 'Their account name'"
                    :error="play.errors.address"
                    ><input
                        :id="id"
                        v-model="play.address"
                        class="input"
                        :placeholder="
                            play.channel === 'email' ? 'asha@example.com' : play.channel === 'whatsapp' ? '+91 55500 12345' : 'asha.travels'
                        "
                        required
                /></Field>
            </template>
            <Field v-slot="{ id }" label="What they write" :error="play.errors.body">
                <textarea
                    :id="id"
                    v-model="play.body"
                    class="input"
                    rows="4"
                    placeholder="Hi, we are 2 adults and want Bhutan for 5 nights from 10 March. Budget 60000 each."
                    required
                />
            </Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="box.play = false">Cancel</button
            ><button form="play-form" class="btn btn-cta" :disabled="play.processing">Let it come in</button></template
        >
    </Modal>
</template>
