<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import StartBox from '@/components/itineraries/StartBox.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Pager from '@/components/ui/Pager.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { ago, date, money, nights, plural } from '@/lib/format';
import { setQuery } from '@/lib/query';
import { versionStatus } from '@/lib/words';

const props = defineProps({
    tab: String,
    filters: Object,
    amounts: Object,
    plans: Array,
    copies: Array,
    versions: Object,
    categories: Array,
    hotelCategories: Array,
    limit: Object,
});
const tabs = { masters: ['Master plans', 'crown'], copies: ['Saved copies', 'copy'], sent: ['Sent and drafts', 'send'] };
const mayMake = computed(() => can('itineraries', MAKE));
const icons = [
    [/bhutan|manali|ladakh|himachal|sikkim|nepal|kashmir/i, 'mountain'],
    [/bali|goa|maldives|andaman|beach|phuket|thai/i, 'beach'],
    [/santorini|greece|europe|rajasthan|paris/i, 'building-castle'],
    [/kerala|japan/i, 'torii'],
    [/dubai|singapore/i, 'building-skyscraper'],
];
const iconOf = (place) => icons.find(([word]) => word.test(place))?.[1] ?? 'route';
const ready = computed(() => props.plans.filter((p) => !p.is_admin_only));
const base = computed(() => props.plans.find((p) => p.is_admin_only));
const box = reactive({ start: false, plan: null, create: false, about: false });
const use = (plan) => Object.assign(box, { start: true, plan });
const form = useForm({ name: '', destination: '', nights: 4, hotel_category: '3 Star', from_id: null });
const create = () => form.post(route('itineraries.templates.store'), { onSuccess: () => (box.create = false) });
const everyPlan = computed(() => ready.value.flatMap((p) => p.lengths.map((l) => ({ id: l.id, label: `${p.name}, ${l.label}` }))));
const star = (copy) => router.post(route('itineraries.templates.favourite', copy.id), {}, { preserveScroll: true });
async function remove(item, ids) {
    if (
        await ask(`Remove ${item.name}?`, {
            text:
                ids.length > 1
                    ? `All ${ids.length} lengths go. Open the plan to remove only one.`
                    : 'Itineraries already made from it stay as they are.',
            action: 'Remove',
            danger: true,
        })
    )
        ids.forEach((id) => router.delete(route('itineraries.templates.destroy', id), { preserveScroll: true, async: ids.length > 1 }));
}
</script>

<template>
    <PageHead title="Itineraries" sub="Start from a ready plan, make it theirs, and send it as a page they can approve.">
        <button v-if="base" type="button" class="btn btn-ghost" @click="box.about = true"><Icon name="crown" />How the master works</button>
        <button v-if="can('itineraries', CHECK)" type="button" class="btn btn-cta" @click="box.create = true">
            <Icon name="plus" />New master plan
        </button>
    </PageHead>

    <div class="mb-4 flex flex-wrap items-center gap-3">
        <nav class="seg" aria-label="Itineraries">
            <Link
                v-for="([label, icon], key) in tabs"
                :key="key"
                :href="route('itineraries.index', key === 'masters' ? {} : { tab: key })"
                :class="{ on: tab === key }"
                preserve-scroll
                ><Icon :name="icon" :size="15" />{{ label }} <b class="num font-semibold text-mut">{{ amounts[key] }}</b></Link
            >
        </nav>
        <SearchBox
            class="min-w-[200px] flex-1 sm:max-w-xs"
            :placeholder="tab === 'sent' ? 'Search title or traveller' : 'Search plans'"
            :value="filters.q"
            @search="(q) => setQuery({ q: q || null, page: null })"
        />
        <span v-if="limit.of" class="hint">{{ limit.used }} of {{ limit.of }} templates of your own</span>
    </div>

    <template v-if="tab === 'masters'">
        <Empty
            v-if="!plans.length"
            icon="route"
            :title="filters.q ? 'No plan matches' : 'No master plan yet'"
            text="A master is a trip you sell often. Write it once, then every itinerary starts from it."
            class="card"
        />
        <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <article v-for="plan in ready" :key="plan.name" class="card flex flex-col">
                <header class="mb-3 flex items-start justify-between">
                    <span class="flex size-11 items-center justify-center overflow-hidden rounded-xl bg-g100 text-brand"
                        ><img v-if="plan.cover" :src="plan.cover" alt="" class="size-full object-cover" /><Icon
                            v-else
                            :name="iconOf(plan.destination)"
                            :size="21" /></span
                    ><Menu v-if="can('itineraries', CHECK)" width="180px"
                        ><Link :href="route('itineraries.templates.edit', { template: plan.lengths[0].id, edit: 1 })" class="item"
                            ><Icon name="pencil" />Edit</Link
                        ><button
                            type="button"
                            class="item danger"
                            @click="
                                remove(
                                    plan,
                                    plan.lengths.map((l) => l.id),
                                )
                            "
                        >
                            <Icon name="trash" />Remove
                        </button></Menu
                    >
                </header>
                <h2 class="h3">{{ plan.name }}</h2>
                <p class="hint">{{ [plan.destination, plan.hotel_category].filter(Boolean).join(', ') }}</p>
                <div class="my-2.5 flex flex-wrap gap-1">
                    <Link
                        v-for="l in plan.lengths"
                        :key="l.id"
                        :href="mayMake ? route('itineraries.templates.edit', l.id) : route('itineraries.templates.download', [l.id, 'pdf'])"
                        class="badge tone-green hover:underline"
                        >{{ l.label }}</Link
                    >
                </div>
                <p class="line-clamp-3 text-[12.5px] text-ink2">{{ plan.route || plan.days.join(', ') }}</p>
                <div v-if="mayMake" class="mt-auto flex gap-2 pt-4">
                    <Link :href="route('itineraries.templates.edit', plan.lengths[0].id)" class="btn btn-ghost btn-sm"
                        ><Icon name="eye" :size="14" />Preview</Link
                    ><button type="button" class="btn btn-cta btn-sm" @click="use(plan)"><Icon name="user-plus" :size="14" />Use it</button>
                </div>
            </article>
            <article v-if="base" class="deep flex flex-col rounded-[20px] p-5">
                <header class="mb-3 flex items-start justify-between">
                    <span class="flex size-11 items-center justify-center rounded-xl bg-white/15"><Icon name="crown" :size="21" /></span
                    ><span class="badge bg-white/15">Admin</span>
                </header>
                <h2 class="h3">{{ base.name }}</h2>
                <p class="text-[12px] text-[#b6e7d5]">Never sent to anyone</p>
                <p class="mt-2 text-[12.5px] text-[#dbf3ea]">
                    Your standard included list, notes and closing words. Every new master starts with them.
                </p>
                <Link
                    v-if="mayMake"
                    :href="route('itineraries.templates.edit', base.lengths[0].id)"
                    class="btn btn-sm mt-auto self-start bg-white/15 text-white hover:bg-white/25"
                    ><Icon name="eye" :size="14" />Open it</Link
                >
            </article>
        </div>
    </template>

    <template v-else-if="tab === 'copies'">
        <div class="mb-3 flex flex-wrap gap-1.5">
            <button type="button" class="chip" :class="{ on: !filters.category }" @click="setQuery({ category: null })">All</button
            ><button
                type="button"
                class="chip"
                :class="{ on: filters.category === 'favourites' }"
                @click="setQuery({ category: 'favourites' })"
            >
                <Icon name="star" :size="13" />Favourites</button
            ><button
                v-for="c in categories"
                :key="c"
                type="button"
                class="chip"
                :class="{ on: filters.category === c }"
                @click="setQuery({ category: c })"
            >
                {{ c }}
            </button>
        </div>
        <Empty
            v-if="!copies.length"
            icon="copy"
            title="No saved copy here"
            text="Open any itinerary and choose Save as a reusable copy."
            class="card"
        />
        <div v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <article v-for="copy in copies" :key="copy.id" class="card">
                <header class="flex items-start gap-3">
                    <button
                        type="button"
                        class="mt-0.5"
                        :class="copy.is_favourite ? 'text-[#c98500]' : 'text-mut hover:text-[#c98500]'"
                        :aria-pressed="copy.is_favourite"
                        :aria-label="copy.is_favourite ? 'Remove from favourites' : 'Add to favourites'"
                        @click="star(copy)"
                    >
                        <Icon name="star" :size="18" :class="copy.is_favourite && 'fill-current'" />
                    </button>
                    <div class="min-w-0 flex-1">
                        <h2 class="h3 truncate">{{ copy.name }}</h2>
                        <p class="hint">{{ copy.title }}, {{ nights(copy.nights) }}</p>
                    </div>
                    <span v-if="copy.category" class="badge tone-purple">{{ copy.category }}</span>
                </header>
                <p class="hint mt-2">
                    {{
                        [
                            copy.for ? `Made for ${copy.for}` : null,
                            copy.source ? `from ${copy.source}` : null,
                            copy.by ? `by ${copy.by}` : null,
                            ago(copy.updated_at),
                        ]
                            .filter(Boolean)
                            .join(', ')
                    }}
                </p>
                <div v-if="mayMake" class="mt-3 flex gap-2">
                    <Link :href="route('itineraries.templates.edit', copy.id)" class="btn btn-ghost btn-sm"
                        ><Icon name="eye" :size="14" />Open</Link
                    ><button type="button" class="btn btn-cta btn-sm" @click="use(copy)"><Icon name="user-plus" :size="14" />Use it</button
                    ><button
                        type="button"
                        class="btn btn-ghost btn-icon ml-auto"
                        :aria-label="`Remove ${copy.name}`"
                        @click="remove(copy, [copy.id])"
                    >
                        <Icon name="trash" :size="15" />
                    </button>
                </div>
            </article>
        </div>
    </template>

    <section v-else class="card card-flush">
        <div class="flex flex-wrap gap-1.5 px-5 pt-4 pb-3">
            <button
                v-for="(label, key) in { '': 'All', draft: 'Drafts', sent: 'Sent', approved: 'Approved' }"
                :key="key"
                type="button"
                class="chip"
                :class="{ on: (filters.status ?? '') === key }"
                @click="setQuery({ status: key || null, page: null })"
            >
                {{ label }}
            </button>
        </div>
        <Empty
            v-if="!versions.data.length"
            icon="send"
            title="Nothing here"
            text="Itineraries you make for travellers are listed here with who opened them."
        />
        <div v-else class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Itinerary</th>
                        <th>Traveller</th>
                        <th>Status</th>
                        <th class="right">Price</th>
                        <th>Sent</th>
                        <th>Opened</th>
                        <th>Valid until</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="v in versions.data" :key="v.id">
                        <td>
                            <Link :href="route('itineraries.show', v.id)" class="row-link font-semibold">{{ v.title }}</Link><span
                                class="hint block"
                                >{{ v.ref }}, {{ nights(v.nights) }}, version {{ v.number }}</span
                            >
                        </td>
                        <td>
                            <Link v-if="v.lead && can('leads')" :href="route('leads.show', v.lead.id)" class="hover:text-brand">{{
                                v.lead.name
                            }}</Link><span v-else>{{ v.lead?.name }}</span>
                        </td>
                        <td>
                            <span class="badge" :class="`tone-${versionStatus[v.status].tone}`">{{
                                versionStatus[v.status].label
                            }}</span><span v-if="v.change_request" class="badge tone-amber ml-1">Change asked</span>
                        </td>
                        <td class="right num font-semibold">{{ v.total ? money(v.total, v.currency) : '' }}</td>
                        <td>{{ v.sent_at ? ago(v.sent_at) : 'Not sent' }}</td>
                        <td>{{ v.views ? plural(v.views, 'time') : v.sent_at ? 'Not yet' : '' }}</td>
                        <td :class="v.is_expired && 'font-semibold text-red'">
                            {{ v.is_expired ? 'Expired' : v.valid_until ? date(v.valid_until) : '' }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Pager :page="versions" word="itineraries" />
    </section>

    <StartBox v-model:open="box.start" :plan="box.plan" />
    <Modal v-model:open="box.create" title="New master plan" sub="Write it once. Every itinerary for this trip starts from it.">
        <form id="new-master" class="grid grid-cols-2 gap-4" @submit.prevent="create">
            <Field v-slot="{ id }" class="col-span-2" label="Plan name" :error="form.errors.name"
                ><input :id="id" v-model="form.name" class="input" required maxlength="160" placeholder="Sikkim in spring" /></Field
            ><Field v-slot="{ id }" label="Place" :error="form.errors.destination"
                ><input :id="id" v-model="form.destination" class="input" required maxlength="120" placeholder="Sikkim" /></Field
            ><Field v-slot="{ id }" label="Nights" :error="form.errors.nights"
                ><input :id="id" v-model.number="form.nights" type="number" min="0" max="44" class="input" required /></Field
            ><Field v-slot="{ id }" label="Hotel category"
                ><select :id="id" v-model="form.hotel_category" class="input">
                    <option v-for="h in hotelCategories" :key="h">{{ h }}</option>
                </select></Field
            ><Field v-slot="{ id }" label="Start from"
                ><select :id="id" v-model="form.from_id" class="input">
                    <option :value="null">Empty days</option>
                    <option v-for="p in everyPlan" :key="p.id" :value="p.id">{{ p.label }}</option>
                </select></Field
            >
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="box.create = false">Cancel</button
            ><button form="new-master" class="btn btn-cta" :disabled="form.processing">Make the plan</button></template
        >
    </Modal>
    <Modal v-model:open="box.about" title="How the master works" width="560px"
        ><ol class="flex flex-col gap-3 text-[13px] [&_b]:block [&>li]:flex [&>li]:gap-3">
            <li
                v-for="([title, text], i) in [
                    ['You write a master once', 'One plan for each place and length, with blanks where a name, date or price goes.'],
                    [
                        'A lead gets a copy',
                        'The name, dates, people, pickup and hotel come from the lead. The price comes from your approved list for that many nights.',
                    ],
                    ['You change the copy, not the master', 'Add a day, swap a hotel, give a discount. Nobody else sees it.'],
                    ['Every sent version is kept', 'A change after sending makes version 2. You can always read what the traveller saw.'],
                    ['Good copies can be kept', 'Save one as a reusable copy, or, if you are allowed to, write it into the master.'],
                ]"
                :key="title"
            >
                <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-g100 text-[12px] font-bold text-brand">{{
                    i + 1
                }}</span><span
                    ><b>{{ title }}</b
                    >{{ text }}</span
                >
            </li>
        </ol></Modal
    >
</template>
