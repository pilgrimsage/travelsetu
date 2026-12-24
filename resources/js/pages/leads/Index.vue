<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import LeadForm from '@/components/leads/LeadForm.vue';
import LeadImport from '@/components/leads/LeadImport.vue';
import LeadInsights from '@/components/leads/LeadInsights.vue';
import LostBox from '@/components/leads/LostBox.vue';
import TransferBox from '@/components/leads/TransferBox.vue';
import Avatar from '@/components/ui/Avatar.vue';
import ChannelBadge from '@/components/ui/ChannelBadge.vue';
import DateRange from '@/components/ui/DateRange.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Pager from '@/components/ui/Pager.vue';
import Ring from '@/components/ui/Ring.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import Stat from '@/components/ui/Stat.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { ago, dateTime, money, nights, number, plural, shortDate } from '@/lib/format';
import { setQuery, withQuery } from '@/lib/query';
import { channels, labels, leadStatus, temperature } from '@/lib/words';

const props = defineProps({
    range: Object,
    filters: Object,
    tab: String,
    numbers: Object,
    b2bCount: Number,
    leads: Object,
    insights: Object,
    options: Object,
});

const adding = ref(new URLSearchParams(window.location.search).has('new'));
const importing = ref(false);
const filtering = ref(false);
const looking = ref(null);
const selected = ref([]);
const lost = ref({ open: false, lead: null });
const transfer = ref({ open: false, lead: null });

const share = (n) => (props.numbers.total ? `${Math.round((n / props.numbers.total) * 100)}% of all leads` : 'No leads yet');
const cards = computed(() => [
    { show: null, label: 'Total leads', value: props.numbers.total, text: props.range.label, icon: 'users', tone: 'green' },
    { show: 'ai', label: 'AI replied', value: props.numbers.ai, text: share(props.numbers.ai), icon: 'sparkles', tone: 'blue' },
    {
        show: 'qualified',
        label: 'Qualified',
        value: props.numbers.qualified,
        text: share(props.numbers.qualified),
        icon: 'target',
        tone: 'purple',
    },
    { show: 'booked', label: 'Booked', value: props.numbers.booked, text: share(props.numbers.booked), icon: 'briefcase', tone: 'coral' },
    { show: 'lost', label: 'Lost', value: props.numbers.lost, text: share(props.numbers.lost), icon: 'circle-x', tone: 'red' },
]);
const chosen = computed(() =>
    [
        props.filters.q && ['q', `“${props.filters.q}”`],
        props.filters.show && [
            'show',
            { ai: 'AI replied', qualified: 'Qualified', booked: 'Booked', lost: 'Lost', call: 'Call now' }[props.filters.show],
        ],
        props.filters.stage && ['stage', `Stage ${props.filters.stage}`],
        props.filters.channel && ['channel', channels[props.filters.channel]?.label],
        props.filters.status && ['status', leadStatus[props.filters.status]?.label],
        props.filters.temperature && ['temperature', temperature[props.filters.temperature]?.label],
        props.filters.label && ['label', labels[props.filters.label]?.label ?? props.filters.label],
        props.filters.agent && [
            'agent',
            props.filters.agent === 'none' ? 'Nobody' : props.options.agents.find((a) => String(a.id) === props.filters.agent)?.name,
        ],
        props.filters.destination && ['destination', props.filters.destination],
        props.filters.campaign && ['campaign', props.options.campaigns[props.filters.campaign] ?? 'Campaign'],
        props.filters.duplicates && ['duplicates', 'Possible duplicates'],
    ].filter(Boolean),
);
const pageIds = computed(() => props.leads?.data.map((lead) => lead.id) ?? []);
const allOn = computed(() => pageIds.value.length > 0 && pageIds.value.every((id) => selected.value.includes(id)));
const draft = ref({});
watch(filtering, (open) => open && (draft.value = { ...props.filters }));
watch(
    () => props.leads?.current_page,
    () => (selected.value = []),
);

const toggleAll = () => (selected.value = allOn.value ? [] : [...pageIds.value]);
const exportUrl = (extra) => {
    const url = new URL(route('leads.export'), window.location.origin);
    new URLSearchParams(window.location.search).forEach((value, key) => url.searchParams.set(key, value));
    Object.entries(extra).forEach(([key, value]) => url.searchParams.set(key, value));

    return url.toString();
};
function applyFilters() {
    filtering.value = false;
    const { channel, status, temperature: heat, label, agent, destination, duplicates } = draft.value;
    setQuery({ channel, status, temperature: heat, label, agent, destination, duplicates });
}
const clearFilters = () =>
    setQuery(
        Object.fromEntries(
            Object.keys(props.filters)
                .filter((key) => key !== 'sort')
                .map((key) => [key, null]),
        ),
    );
async function removeSelected() {
    if (
        await ask(`Delete ${plural(selected.value.length, 'lead')}?`, {
            text: 'Their chats stay in the inbox. Leads with a booking are kept.',
            action: 'Delete',
            danger: true,
        })
    ) {
        router.post(
            route('leads.bulk'),
            { ids: selected.value, action: 'delete' },
            { preserveScroll: true, onSuccess: () => (selected.value = []) },
        );
    }
}
const snooze = (lead, days) => router.post(route('leads.snooze', lead.id), { days }, { preserveScroll: true });
const open = (lead, event) => !event.target.closest('a,button,input,label') && router.visit(route('leads.show', lead.id));
</script>

<template>
    <PageHead title="Leads" sub="Every enquiry from every channel, in one place.">
        <DateRange :range="range" :options="{ all: 'All time', day: 'Today', week: 'Week', month: 'Month' }" />
        <Link
            v-if="can('settings')"
            :href="route('settings.show', 'ads')"
            class="btn btn-ghost btn-icon"
            title="How leads are shared out"
            aria-label="How leads are shared out"
            ><Icon name="settings"
        /></Link>
        <button v-if="can('leads', MAKE)" type="button" class="btn btn-ghost" @click="importing = true">
            <Icon name="upload" :size="16" />Import
        </button>
        <button v-if="can('leads', MAKE)" type="button" class="btn btn-cta" @click="adding = true">
            <Icon name="plus" :size="16" />Add lead
        </button>
    </PageHead>

    <div class="mb-4 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
        <Stat
            v-for="card in cards"
            :key="card.label"
            v-bind="card"
            :value="number(card.value)"
            :href="withQuery({ show: card.show, stage: null })"
            :active="(filters.show ?? null) === card.show && !filters.stage"
        />
    </div>

    <ol class="mb-4 grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
        <li v-for="stage in numbers.stages" :key="stage.stage">
            <Link
                :href="withQuery({ stage: String(stage.stage) === filters.stage ? null : stage.stage, show: null })"
                preserve-scroll
                class="flex h-full items-center gap-3 rounded-2xl border px-4 py-3 transition"
                :class="String(stage.stage) === filters.stage ? 'border-g500 bg-g50' : 'border-line bg-card hover:border-g300'"
            >
                <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-g100 text-[15px] font-bold text-brand">{{
                    stage.count
                }}</span>
                <span class="min-w-0"
                    ><span class="block text-[13px] font-semibold">{{ stage.stage }}. {{ stage.name }}</span
                    ><span class="hint clamp-1 block">{{ stage.note }}</span></span
                >
            </Link>
        </li>
    </ol>

    <div v-if="numbers.call" class="mb-4 flex flex-wrap items-center gap-3 rounded-2xl bg-red-bg px-4 py-3 text-[13px] text-red">
        <Icon name="phone-call" /><span class="min-w-[220px] flex-1"
            ><b>{{ plural(numbers.call, 'lead') }} went quiet for 8 days.</b> The automatic reminders are finished. A person should call
            now.</span
        >
        <Link :href="withQuery({ show: 'call', stage: null })" class="btn btn-ghost btn-sm">Show them</Link>
        <Link v-if="can('calls')" :href="route('calls.index')" class="btn btn-ghost btn-sm">Open the call queue</Link>
    </div>

    <div class="mb-4 flex">
        <nav class="seg" aria-label="Lists">
            <Link
                v-for="[key, label, icon, count] in [
                    ['all', 'All leads', 'list', numbers.total],
                    ['b2b', 'B2B', 'building', b2bCount],
                    ['insights', 'Insights', 'chart-bar', null],
                ]"
                :key="key"
                :href="withQuery({ tab: key === 'all' ? null : key })"
                preserve-scroll
                :class="{ on: tab === key }"
                :aria-current="tab === key ? 'page' : undefined"
            >
                <Icon :name="icon" :size="15" />{{ label }}<span v-if="count" class="text-[11px] opacity-70">{{ number(count) }}</span>
            </Link>
        </nav>
    </div>

    <LeadInsights v-if="tab === 'insights' && insights" :data="insights" :period="range.label" />

    <section v-else-if="leads" class="card card-flush">
        <header class="flex flex-wrap items-center gap-2.5 px-5 py-4">
            <h2 class="h3 mr-auto">
                {{ tab === 'b2b' ? 'Business clients' : 'Leads' }} <span class="font-normal text-mut">({{ number(leads.total) }})</span>
            </h2>
            <SearchBox class="w-full sm:w-60" placeholder="Name, phone or place" :value="filters.q" @search="(q) => setQuery({ q })" />
            <select
                class="input input-sm w-auto"
                aria-label="Sort"
                :value="filters.sort ?? ''"
                @change="setQuery({ sort: $event.target.value })"
            >
                <option value="">Newest first</option>
                <option value="follow_up">Next follow-up</option>
                <option value="travel">Travel date</option>
                <option value="value">Highest value</option>
                <option value="score">Highest score</option>
                <option value="name">Name</option>
            </select>
            <button type="button" class="btn btn-ghost btn-sm" @click="filtering = true"><Icon name="filter" :size="15" />Filter</button>
            <Menu v-if="can('leads', CHECK)" width="200px">
                <template #trigger="{ toggle }"
                    ><button type="button" class="btn btn-ghost btn-sm" @click.stop="toggle">
                        <Icon name="download" :size="15" />Export
                    </button></template
                >
                <a class="item" :href="exportUrl({ format: 'xlsx' })"><Icon name="table" />Excel, these leads</a>
                <a class="item" :href="exportUrl({ format: 'csv' })"><Icon name="file-text" />CSV, these leads</a>
            </Menu>
        </header>
        <div v-if="chosen.length" class="flex flex-wrap items-center gap-1.5 px-5 pb-3">
            <button
                v-for="[key, label] in chosen"
                :key="key"
                type="button"
                class="chip on"
                :aria-label="`Remove ${label}`"
                @click="setQuery({ [key]: null })"
            >
                {{ label }}<Icon name="x" :size="12" />
            </button>
            <button type="button" class="btn btn-plain btn-sm" @click="clearFilters">Clear all</button>
        </div>

        <Transition name="fade">
            <div v-if="selected.length" class="flex flex-wrap items-center gap-2 bg-g50 px-5 py-2.5 text-[13px]">
                <b class="mr-auto text-brand">{{ plural(selected.length, 'lead') }} chosen</b>
                <button type="button" class="btn btn-ghost btn-sm" @click="transfer = { open: true, lead: null }">
                    <Icon name="user-check" :size="14" />Give to
                </button>
                <a v-if="can('leads', CHECK)" :href="exportUrl({ ids: selected.join(','), format: 'xlsx' })" class="btn btn-ghost btn-sm"
                    ><Icon name="download" :size="14" />Export</a
                >
                <button type="button" class="btn btn-ghost btn-sm" @click="lost = { open: true, lead: null }">
                    <Icon name="circle-x" :size="14" />Mark lost
                </button>
                <button v-if="can('leads', CHECK)" type="button" class="btn btn-danger btn-sm" @click="removeSelected">
                    <Icon name="trash" :size="14" />Delete
                </button>
            </div>
        </Transition>

        <Empty
            v-if="!leads.data.length"
            icon="user-plus"
            :title="chosen.length ? 'No lead matches these filters' : 'No leads yet'"
            :text="
                chosen.length
                    ? 'Try fewer filters or a longer period.'
                    : 'Add one by hand, import a list, or connect a channel so they arrive by themselves.'
            "
        >
            <button v-if="chosen.length" type="button" class="btn btn-ghost" @click="clearFilters">Clear the filters</button>
            <button v-else-if="can('leads', MAKE)" type="button" class="btn btn-cta" @click="adding = true">Add your first lead</button>
        </Empty>
        <div v-else class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th v-if="can('leads', MAKE)" scope="col" class="w-9">
                            <input
                                type="checkbox"
                                class="check"
                                :checked="allOn"
                                aria-label="Choose every lead on this page"
                                @change="toggleAll"
                            />
                        </th>
                        <th scope="col">Lead</th>
                        <th scope="col">Channel</th>
                        <th scope="col">Trip</th>
                        <th scope="col">Value</th>
                        <th scope="col">Status</th>
                        <th scope="col">Stage</th>
                        <th scope="col">Score</th>
                        <th scope="col">Agent</th>
                        <th scope="col">Last activity</th>
                        <th scope="col">Next follow-up</th>
                        <th scope="col" class="stay"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="lead in leads.data" :key="lead.id" class="row-link" @click="open(lead, $event)">
                        <td v-if="can('leads', MAKE)">
                            <input v-model="selected" type="checkbox" class="check" :value="lead.id" :aria-label="`Choose ${lead.name}`" />
                        </td>
                        <td class="min-w-[230px]">
                            <div class="flex items-center gap-3">
                                <Avatar :name="lead.name" :size="36" />
                                <div class="min-w-0">
                                    <Link :href="route('leads.show', lead.id)" class="font-semibold hover:text-brand">{{ lead.name }}</Link>
                                    <StatusBadge v-for="label in lead.labels" :key="label" set="labels" :value="label" class="ml-1.5" />
                                    <span class="hint block">{{ lead.phone ?? lead.email ?? 'No contact yet' }}</span>
                                </div>
                            </div>
                        </td>
                        <td><ChannelBadge :channel="lead.channel" /></td>
                        <td class="min-w-[185px]">
                            {{ lead.destination ?? 'Not known yet'
                            }}<span class="hint block">{{
                                [nights(lead.nights), lead.people && plural(lead.people, 'person', 'people'), shortDate(lead.travel_date)]
                                    .filter(Boolean)
                                    .join(', ')
                            }}</span>
                        </td>
                        <td class="num whitespace-nowrap">
                            <template v-if="lead.value"
                                >{{ money(lead.value)
                                }}<span class="hint block">{{ lead.is_quoted ? 'quoted' : 'their budget' }}</span></template
                            >
                        </td>
                        <td>
                            <StatusBadge :value="lead.status" /><span v-if="lead.lost_reason" class="hint mt-0.5 block max-w-[130px]">{{
                                lead.lost_reason
                            }}</span>
                        </td>
                        <td class="min-w-[130px]">
                            <span class="block text-[12.5px] font-medium">{{
                                lead.stage.stage ? `Stage ${lead.stage.stage}` : 'Closed'
                            }}</span>
                            <span class="hint block">{{ lead.stage.detail }}</span>
                            <span
                                v-if="lead.gates.length"
                                class="hint inline-flex items-center gap-1"
                                :class="lead.gates.every((g) => g.met) ? 'text-g600' : ''"
                                ><Icon :name="lead.gates.every((g) => g.met) ? 'check' : 'lock'" :size="11" />{{
                                    lead.gates.filter((g) => g.met).length
                                }}
                                of {{ lead.gates.length }} checks</span
                            >
                        </td>
                        <td>
                            <button
                                type="button"
                                class="flex items-center gap-2"
                                :aria-label="`Score ${lead.score}. Show why`"
                                @click="looking = lead"
                            >
                                <Ring :value="lead.score" :size="34" /><StatusBadge
                                    v-if="lead.is_open"
                                    set="temperature"
                                    :value="lead.temperature"
                                />
                            </button>
                        </td>
                        <td class="whitespace-nowrap">{{ lead.agent?.name ?? 'Nobody' }}</td>
                        <td class="whitespace-nowrap text-ink3">{{ ago(lead.activity) }}</td>
                        <td class="whitespace-nowrap">
                            <template v-if="lead.follow_up"
                                ><span :class="lead.follow_up.is_late ? 'font-semibold text-red' : ''">{{ ago(lead.follow_up.at) }}</span
                                ><span class="hint block"
                                    >{{ lead.follow_up.label }}, {{ lead.follow_up.step }} of {{ lead.follow_up.of }}</span
                                ></template
                            >
                            <span v-else class="hint">Nothing planned</span>
                        </td>
                        <td class="stay">
                            <Menu :label="`Actions for ${lead.name}`">
                                <template #default="{ close }">
                                    <Link class="item" :href="route('leads.show', lead.id)"><Icon name="id" />Full record</Link>
                                    <Link v-if="can('inbox')" class="item" :href="route('leads.show', { lead: lead.id, tab: 'inbox' })"
                                        ><Icon name="message" />Conversation</Link
                                    >
                                    <Link
                                        v-if="can('itineraries')"
                                        class="item"
                                        :href="route('leads.show', { lead: lead.id, tab: 'itineraries' })"
                                        ><Icon name="route" />Send an itinerary</Link
                                    >
                                    <Link v-if="can('calls')" class="item" :href="route('leads.show', { lead: lead.id, tab: 'calls' })"
                                        ><Icon name="phone-call" />Call</Link
                                    >
                                    <template v-if="can('leads', MAKE)">
                                        <hr />
                                        <button type="button" class="item" @click="((transfer = { open: true, lead }), close())">
                                            <Icon name="user-check" />Hand over
                                        </button>
                                        <button v-if="lead.follow_up" type="button" class="item" @click="(snooze(lead, 1), close())">
                                            <Icon name="clock" />Follow up a day later
                                        </button>
                                        <button
                                            v-if="lead.is_open"
                                            type="button"
                                            class="item danger"
                                            @click="((lost = { open: true, lead }), close())"
                                        >
                                            <Icon name="circle-x" />Mark lost
                                        </button>
                                    </template>
                                    <a class="item" :href="exportUrl({ ids: lead.id, format: 'xlsx' })"
                                        ><Icon name="download" />Export this lead</a
                                    >
                                </template>
                            </Menu>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pager :page="leads" word="leads" :sizes="[10, 25, 50]" />
    </section>

    <Modal
        :open="looking !== null"
        :title="looking?.name"
        :sub="looking ? `${looking.ref}, score ${looking.score} of 100` : ''"
        width="460px"
        @update:open="looking = null"
    >
        <template v-if="looking">
            <h3 class="h3 mb-1">Why this score</h3>
            <ul class="rows mb-5">
                <li v-for="part in looking.parts" :key="part.label">
                    <span class="flex items-center gap-2" :class="!part.met && 'text-mut'"
                        ><Icon :name="part.met ? 'circle-check' : 'circle-dashed'" :size="17" :class="part.met && 'text-g500'" />{{
                            part.label
                        }}</span
                    ><b class="num">{{ part.met ? part.points : 0 }} of {{ part.points }}</b>
                </li>
            </ul>
            <template v-if="looking.gates.length">
                <h3 class="h3 mb-1">Checks before the next stage</h3>
                <ul class="rows mb-5">
                    <li v-for="gate in looking.gates" :key="gate.label">
                        <span class="flex items-center gap-2" :class="!gate.met && 'text-mut'"
                            ><Icon :name="gate.met ? 'circle-check' : 'lock'" :size="17" :class="gate.met && 'text-g500'" />{{
                                gate.label
                            }}</span
                        >
                    </li>
                </ul>
            </template>
            <p v-if="looking.follow_up" class="panel text-[13px]">
                <b>{{ looking.follow_up.label }}</b><br />{{ dateTime(looking.follow_up.at) }}, step {{ looking.follow_up.step }} of
                {{ looking.follow_up.of }}
            </p>
        </template>
        <template #foot
            ><Link v-if="looking" :href="route('leads.show', looking.id)" class="btn btn-cta">Open the full record</Link></template
        >
    </Modal>

    <Modal v-model:open="filtering" title="Filter leads" side width="400px">
        <form id="filter-form" class="flex flex-col gap-4" @submit.prevent="applyFilters">
            <Field v-slot="{ id }" label="Channel"
                ><select :id="id" v-model="draft.channel" class="input">
                    <option :value="null">Any</option>
                    <option v-for="c in options.channels" :key="c.value" :value="c.value">{{ c.label }}</option>
                </select></Field
            >
            <Field v-slot="{ id }" label="Status"
                ><select :id="id" v-model="draft.status" class="input">
                    <option :value="null">Any</option>
                    <option v-for="(s, key) in leadStatus" :key="key" :value="key">{{ s.label }}</option>
                </select></Field
            >
            <Field v-slot="{ id }" label="Agent"
                ><select :id="id" v-model="draft.agent" class="input">
                    <option :value="null">Anyone</option>
                    <option value="none">Nobody yet</option>
                    <option v-for="a in options.agents" :key="a.id" :value="String(a.id)">{{ a.name }}</option>
                </select></Field
            >
            <Field v-slot="{ id }" label="Destination"
                ><select :id="id" v-model="draft.destination" class="input">
                    <option :value="null">Anywhere</option>
                    <option v-for="d in options.destinations" :key="d">{{ d }}</option>
                </select></Field
            >
            <Field v-slot="{ id }" label="Label"
                ><select :id="id" v-model="draft.label" class="input">
                    <option :value="null">Any</option>
                    <option v-for="(l, key) in labels" :key="key" :value="key">{{ l.label }}</option>
                    <option v-for="own in options.labels" :key="own">{{ own }}</option>
                </select></Field
            >
            <Field v-slot="{ id }" label="How warm"
                ><select :id="id" v-model="draft.temperature" class="input">
                    <option :value="null">Any</option>
                    <option v-for="(t, key) in temperature" :key="key" :value="key">{{ t.label }}</option>
                </select></Field
            >
            <label class="flex items-center gap-2.5 text-[13px]"
                ><input v-model="draft.duplicates" type="checkbox" class="check" />Only possible duplicates</label
            >
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="((filtering = false), clearFilters())">Clear all</button
            ><button form="filter-form" class="btn btn-cta">Show leads</button></template
        >
    </Modal>

    <LeadForm v-model:open="adding" :channels="options.channels" :agents="options.agents" :destinations="options.destinations" />
    <LeadImport v-model:open="importing" :agents="options.agents" />
    <LostBox v-model:open="lost.open" :lead="lost.lead" :ids="selected" :reasons="options.lostReasons" @done="selected = []" />
    <TransferBox v-model:open="transfer.open" :lead="transfer.lead" :ids="selected" :team="options.agents" @done="selected = []" />
</template>
