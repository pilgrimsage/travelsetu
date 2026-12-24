<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import AutomationBox from '@/components/leads/AutomationBox.vue';
import LeadForm from '@/components/leads/LeadForm.vue';
import LostBox from '@/components/leads/LostBox.vue';
import TransferBox from '@/components/leads/TransferBox.vue';
import Bookings from '@/components/leads/tabs/Bookings.vue';
import Calendar from '@/components/leads/tabs/Calendar.vue';
import Calls from '@/components/leads/tabs/Calls.vue';
import Documents from '@/components/leads/tabs/Documents.vue';
import Feedback from '@/components/leads/tabs/Feedback.vue';
import Inbox from '@/components/leads/tabs/Inbox.vue';
import Itineraries from '@/components/leads/tabs/Itineraries.vue';
import Notes from '@/components/leads/tabs/Notes.vue';
import Overview from '@/components/leads/tabs/Overview.vue';
import Payments from '@/components/leads/tabs/Payments.vue';
import Timeline from '@/components/leads/tabs/Timeline.vue';
import Avatar from '@/components/ui/Avatar.vue';
import ChannelBadge from '@/components/ui/ChannelBadge.vue';
import Empty from '@/components/ui/Empty.vue';
import Menu from '@/components/ui/Menu.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { ago, date, dateTime, money, nights, people } from '@/lib/format';
import { labels } from '@/lib/words';

const props = defineProps({ lead: Object, tab: String, data: Object, tabCounts: Object, options: Object });
const tabs = [
    ['overview', 'Overview', 'layout-grid', Overview, null],
    ['inbox', 'Messages', 'inbox', Inbox, 'inbox'],
    ['itineraries', 'Itineraries', 'route', Itineraries, 'itineraries'],
    ['bookings', 'Booking', 'briefcase', Bookings, 'bookings'],
    ['documents', 'Documents', 'file-text', Documents, 'documents'],
    ['payments', 'Payments', 'receipt', Payments, 'payments'],
    ['calendar', 'Calendar', 'calendar-event', Calendar, 'calendar'],
    ['calls', 'Calls', 'phone-call', Calls, 'calls'],
    ['feedback', 'Feedback', 'star', Feedback, 'feedback'],
    ['timeline', 'Timeline', 'timeline-event', Timeline, null],
    ['notes', 'Notes', 'edit', Notes, null],
];
const shown = computed(() => tabs.filter(([, , , , page]) => !page || can(page)));
const current = computed(() => tabs.find(([key]) => key === props.tab));
const box = reactive({ edit: false, lost: false, transfer: false, automation: false });
const loading = ref(null);
const mayChange = computed(() => can('leads', MAKE));

const url = (tab) => route('leads.show', { lead: props.lead.id, ...(tab === 'overview' ? {} : { tab }) });
const go = (tab) =>
    router.visit(url(tab), {
        preserveState: true,
        preserveScroll: true,
        only: ['tab', 'data', 'lead', 'tabCounts'],
        onStart: () => (loading.value = tab),
        onFinish: () => (loading.value = null),
    });
// The team's labels, and what a rule put on this lead. Those can be taken off here.
const labelChoices = computed(() => ({
    ...Object.fromEntries(Object.entries(labels).filter(([key, label]) => !label.isAuto || props.lead.labels.includes(key))),
    ...Object.fromEntries(props.lead.labels.filter((key) => !labels[key]).map((key) => [key, { label: key, icon: 'tag' }])),
}));
const flipLabel = (key) =>
    router.post(
        route('leads.labels', props.lead.id),
        { labels: props.lead.labels.includes(key) ? props.lead.labels.filter((l) => l !== key) : [...props.lead.labels, key] },
        { preserveScroll: true, only: ['lead'] },
    );
const followUp = (action) => router.post(route('leads.follow-up', props.lead.id), { action }, { preserveScroll: true });
async function remove() {
    if (
        await ask(`Delete ${props.lead.name}?`, {
            text: 'The chat stays in the inbox. Everything else about this lead goes.',
            action: 'Delete',
            danger: true,
        })
    )
        router.delete(route('leads.destroy', props.lead.id));
}
</script>

<template>
    <Head :title="lead.name" />
    <Link :href="route('leads.index')" class="mb-3 inline-flex items-center gap-1 text-[12.5px] font-medium text-ink3 hover:text-brand"
        ><Icon name="chevron-left" :size="14" />All leads</Link
    >

    <section class="card mb-4">
        <div class="flex flex-wrap items-start gap-x-4 gap-y-3">
            <Avatar :name="lead.name" :size="54" />
            <div class="min-w-[200px] flex-1">
                <h1 class="text-[21px] leading-tight font-semibold">{{ lead.name }}</h1>
                <p class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1.5">
                    <span class="text-[12.5px] font-semibold text-ink2">{{ lead.ref }}</span><ChannelBadge
                        :channel="lead.channel"
                    /><StatusBadge :value="lead.status" /><StatusBadge
                        v-if="lead.is_open"
                        set="temperature"
                        :value="lead.temperature"
                    /><StatusBadge v-for="label in lead.labels" :key="label" set="labels" :value="label" />
                </p>
                <p class="hint mt-1.5">
                    Came in {{ dateTime(lead.created_at) }}, {{ ago(lead.created_at)
                    }}{{ lead.lost_reason ? `. Lost: ${lead.lost_reason}` : '' }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a
                    v-if="lead.phone"
                    :href="`tel:${lead.phone}`"
                    class="btn btn-ghost btn-icon"
                    :aria-label="`Call ${lead.phone}`"
                    :title="lead.phone"
                    ><Icon name="phone" :size="16"
                /></a>
                <template v-if="mayChange">
                    <button
                        type="button"
                        class="btn btn-ghost btn-sm"
                        :class="lead.automation.paused ? '!text-red' : ''"
                        @click="box.automation = true"
                    >
                        <Icon :name="lead.automation.paused ? 'player-pause' : 'bolt'" :size="15" />Automation
                        {{ lead.automation.paused ? 'off' : 'on' }}
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm" @click="box.transfer = true">
                        <Icon name="user-check" :size="15" />Hand over
                    </button>
                    <Menu width="180px"
                        ><template #trigger="{ toggle }"
                            ><button type="button" class="btn btn-ghost btn-sm" @click.stop="toggle">
                                <Icon name="tag" :size="15" />Label
                            </button></template
                        ><button
                            v-for="(label, key) in labelChoices"
                            :key="key"
                            data-stay
                            type="button"
                            class="item"
                            :class="{ on: lead.labels.includes(key) }"
                            @click="flipLabel(key)"
                        >
                            <Icon :name="lead.labels.includes(key) ? 'check' : label.icon" />{{ label.label }}
                        </button></Menu
                    >
                </template>
                <Menu width="210px"
                    ><template #default="{ close }">
                        <button v-if="mayChange" type="button" class="item" @click="((box.edit = true), close())">
                            <Icon name="edit" />Change the details
                        </button>
                        <a class="item" :href="route('leads.export', { ids: lead.id, format: 'xlsx' })"><Icon name="download" />Export</a>
                        <a class="item" :href="route('leads.proof', lead.id)" target="_blank"
                            ><Icon name="file-certificate" />Proof as PDF</a
                        >
                        <template v-if="mayChange"
                            ><hr />
                            <button
                                v-if="lead.is_closed"
                                type="button"
                                class="item"
                                @click="(router.post(route('leads.reopen', lead.id), {}, { preserveScroll: true }), close())"
                            >
                                <Icon name="arrow-back-up" />Open again</button
                            ><button v-else-if="lead.is_open" type="button" class="item danger" @click="((box.lost = true), close())">
                                <Icon name="circle-x" />Mark lost</button
                            ><button
                                v-if="can('leads', CHECK) && !lead.trip"
                                type="button"
                                class="item danger"
                                @click="(remove(), close())"
                            >
                                <Icon name="trash" />Delete
                            </button></template
                        >
                    </template></Menu
                >
            </div>
        </div>

        <dl class="mt-4 grid grid-cols-2 gap-x-5 gap-y-3 border-t border-line pt-4 md:grid-cols-3 xl:grid-cols-6">
            <div>
                <dt class="eyebrow">Destination</dt>
                <dd class="mt-0.5 text-[14.5px] font-semibold">{{ lead.destination ?? 'Not known yet' }}</dd>
                <dd class="hint">{{ nights(lead.nights) }}</dd>
            </div>
            <div>
                <dt class="eyebrow">Travel date</dt>
                <dd class="mt-0.5 text-[14.5px] font-semibold">{{ lead.travel_date ? date(lead.travel_date) : 'Not known yet' }}</dd>
                <dd class="hint">{{ lead.date_flexibility }}</dd>
            </div>
            <div>
                <dt class="eyebrow">Travellers</dt>
                <dd class="mt-0.5 text-[14.5px] font-semibold">{{ lead.people || 'Not known yet' }}</dd>
                <dd class="hint">{{ people(lead.adults, lead.children) }}</dd>
            </div>
            <div>
                <dt class="eyebrow">Value</dt>
                <dd class="mt-0.5 text-[14.5px] font-semibold">{{ lead.value ? money(lead.value) : 'Not known yet' }}</dd>
                <dd class="hint">{{ lead.booked_amount ? 'booked' : lead.quoted_amount ? 'quoted' : lead.value ? 'their budget' : '' }}</dd>
            </div>
            <div>
                <dt class="eyebrow">Score</dt>
                <dd class="mt-0.5 text-[14.5px] font-semibold">{{ lead.score }} of 100</dd>
                <dd class="hint">{{ lead.agent?.name ?? 'Nobody looks after them' }}</dd>
            </div>
            <div>
                <dt class="eyebrow">Follow-up</dt>
                <template v-if="lead.follow_up"
                    ><dd class="mt-0.5 text-[14.5px] font-semibold" :class="lead.follow_up.is_late && 'text-red'">
                        {{ lead.follow_up.is_late ? `Late, ${ago(lead.follow_up.at)}` : ago(lead.follow_up.at) }}
                    </dd>
                    <dd class="hint flex flex-wrap gap-x-1.5">
                        <span>{{ lead.follow_up.label }}</span><button
                            v-if="mayChange"
                            type="button"
                            class="link"
                            @click="followUp('done')"
                        >
                            Done
                        </button>
                    </dd></template
                >
                <dd v-else class="mt-0.5 text-[14.5px] font-semibold text-ink3">Nothing planned</dd>
            </div>
        </dl>

        <p v-if="lead.needs_human" class="mt-4 flex items-start gap-2.5 rounded-xl bg-red-bg px-4 py-3 text-[13px] text-red">
            <Icon name="headset" /><span><b>This traveller needs a person.</b> {{ lead.needs_human_reason }}</span>
        </p>
        <p
            v-else-if="lead.suggestion && !lead.is_closed"
            class="mt-4 flex items-start gap-2.5 rounded-xl bg-purple-bg px-4 py-3 text-[13px] text-purple"
        >
            <Icon name="sparkles" /><span><b>AI suggests:</b> {{ lead.suggestion }}</span>
        </p>
    </section>

    <div class="@container mb-4">
        <nav class="seg !flex" aria-label="Parts of this lead">
            <Link
                v-for="[key, label, icon] in shown"
                :key="key"
                :href="url(key)"
                preserve-state
                preserve-scroll
                :only="['tab', 'data', 'lead', 'tabCounts']"
                :class="{ on: (loading ?? tab) === key }"
                :aria-current="tab === key ? 'page' : undefined"
                @start="loading = key"
                @finish="loading = null"
                ><Icon :name="icon" :size="15" class="@max-[70rem]:hidden" />{{ label
                }}<span v-if="tabCounts[key]" class="text-[11px] opacity-70">{{ tabCounts[key] }}</span></Link
            >
        </nav>
    </div>

    <section v-if="data.locked" class="card">
        <Empty icon="lock" title="Your role can’t open this part" text="Ask the owner of your agency if you need it." />
    </section>
    <component
        :is="current[3]"
        v-else
        :key="`${lead.id}-${tab}`"
        :lead="lead"
        :data="data"
        :options="options"
        @edit="box.edit = true"
        @transfer="box.transfer = true"
        @goto="go"
    />

    <LeadForm v-model:open="box.edit" :lead="lead" :destinations="options.destinations" />
    <LostBox v-model:open="box.lost" :lead="lead" :reasons="options.lostReasons" />
    <TransferBox v-model:open="box.transfer" :lead="lead" :team="options.team" />
    <AutomationBox v-model:open="box.automation" :lead="lead" :automations="options.automations" :reasons="options.pauseReasons" />
</template>
