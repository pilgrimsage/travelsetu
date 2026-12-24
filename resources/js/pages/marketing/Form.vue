<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import AdPreview from '@/components/marketing/AdPreview.vue';
import GroupPicker from '@/components/marketing/GroupPicker.vue';
import LineList from '@/components/marketing/LineList.vue';
import Badge from '@/components/ui/Badge.vue';
import Field from '@/components/ui/Field.vue';
import FileButton from '@/components/ui/FileButton.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import TagInput from '@/components/ui/TagInput.vue';
import { can, CHECK } from '@/lib/access';
import { accountOf, budgetsNeeded, help, platforms as names, tapFor, taps, templates } from '@/lib/campaigns';
import { date, daysUntil, money, number, today, together } from '@/lib/format';
import { postForm, postJson } from '@/lib/http';
import { notice } from '@/lib/notice';
import { useUnsaved } from '@/lib/unsaved';

const props = defineProps({
    campaign: Object,
    start: Object,
    template: String,
    platforms: Object,
    on: Array,
    goals: Array,
    destinations: Array,
    costs: Object,
    limits: Object,
    accounts: Array,
    groups: Array,
    questions: Object,
    hasPrivacyPage: Boolean,
    buttons: Array,
});
const steps = [
    ['Setup', 'Name and goal'],
    ['Audience', 'Who should see it'],
    ['Channels', 'Where it runs'],
    ['Budget and dates', 'How much, and when'],
    ['The ad', 'What they see'],
    ['Check', 'One last look'],
];
const empty = {
    name: '',
    goal: 'Leads',
    channels: ['facebook', 'instagram'],
    budget_kind: 'daily',
    budget: 600,
    starts_on: today(),
    ends_on: '',
    audience: {
        locations: [],
        age: '25-55',
        gender: 'all',
        languages: ['English', 'Hindi'],
        interests: ['Travel'],
        groups: [],
        alike: [],
        without: [],
    },
    creative: {
        destination: '',
        description: '',
        tags: [],
        headline: '',
        text: '',
        cta: 'Get a quote',
        tap: 'form',
        ask: ['travel_date', 'people'],
        first_message: 'Hi, I saw your ad. Can you share the price?',
        photo: null,
        keywords: [],
        headlines: [],
        texts: [],
    },
};
const mix = (from) => ({
    ...empty,
    ...from,
    audience: { ...empty.audience, ...from?.audience },
    creative: { ...empty.creative, ...from?.creative },
});
const pick = (c) => Object.fromEntries(Object.keys(empty).map((key) => [key, c[key] ?? empty[key]]));
// New plans start on platforms the agency uses. A saved campaign keeps its own.
const switchedOn = (channels) => channels.filter((key) => props.on.includes(key));
const first = props.campaign ?? props.start;
const form = useForm({ ...mix(first ? pick(first) : templates[props.template]?.start), status: 'draft' });
if (!props.campaign) form.defaults({ channels: switchedOn(form.channels) }).reset();
const offered = computed(() => Object.entries(props.platforms).filter(([key]) => props.on.includes(key) || form.channels.includes(key)));
const photoUrl = ref(first?.photo_url ?? null);
const step = ref(1);
const bar = ref(null);
// On a phone the button is at the bottom of the page. The next step has to start at its top.
watch(step, async (now) => {
    await nextTick();
    const at = bar.value.children[now - 1];
    bar.value.scrollTo({ left: at.offsetLeft - bar.value.offsetLeft - 8, behavior: 'smooth' });
    if (bar.value.getBoundingClientRect().top < 80) window.scrollBy({ top: bar.value.getBoundingClientRect().top - 80 });
});
const saved = ref(false);
useUnsaved(() => form.isDirty && !saved.value);

// It is in an ad account already. There, every other change would be a new ad.
const isPosted = computed(() => Boolean(props.campaign?.is_posted));
const err = (key) => form.errors[key] ?? Object.entries(form.errors).find(([name]) => name.startsWith(`${key}.`))?.[1] ?? '';

const accountFor = (key) => props.accounts.find((account) => account.provider === accountOf[key]);
const isFree = (key) => ['whatsapp', 'email'].includes(key);
function poster(key) {
    const account = accountFor(key);
    if (!account) return { label: isFree(key) ? 'You share the link' : 'You post it yourself', tone: 'gray' };

    return account.status === 'sandbox' ? { label: 'Practice', tone: 'amber' } : { label: 'Posted from here', tone: 'green' };
}
const posted = computed(() => form.channels.filter(accountFor));
const byHand = computed(() => form.channels.filter((key) => !accountFor(key)));
const list = (keys) => together(keys.map((key) => names[key].label));
const onMeta = computed(() => form.channels.some((key) => accountOf[key] === 'meta_ads'));
const onGoogle = computed(() => form.channels.includes('google'));
const onlyGoogle = computed(() => onGoogle.value && form.channels.length === 1);
const shares = computed(() => budgetsNeeded(form.channels).length);
const groupsAreOff = computed(() => posted.value.some((key) => !accountFor(key).sends_groups));

const people = (low, high) => `${number(low)} to ${number(high)}`;
const spend = computed(() => {
    if (!Number(form.budget)) return 0;
    if (form.budget_kind === 'total') return Number(form.budget);
    const days = form.starts_on && form.ends_on ? daysUntil(form.ends_on) - daysUntil(form.starts_on) + 1 : 30;

    return Number(form.budget) * Math.max(1, days);
});
const cost = computed(() => {
    const known = form.channels.map((c) => Number(props.costs[c])).filter(Boolean);

    return known.length ? known.reduce((a, b) => a + b, 0) / known.length : null;
});
const expected = computed(() =>
    cost.value && spend.value ? [Math.floor(spend.value / (cost.value * 1.2)), Math.ceil(spend.value / (cost.value * 0.85))] : null,
);
const tips = computed(
    () =>
        [
            [
                'Start early for a season. People plan a long trip two or three months ahead.',
                'One campaign for one place. You will see faster what works.',
            ],
            [
                'Begin with the cities your past travellers come from.',
                'Ages 25 to 55 fit most packages. Narrow it later, when you have leads.',
            ],
            [
                'Facebook and Instagram share one ad account and one budget.',
                'Google shows your ad to people who search for the trip at that moment.',
            ],
            [
                cost.value
                    ? `A lead cost you about ${money(Math.round(cost.value))} on these channels lately. The estimate uses that.`
                    : 'There is no recent cost to compare with, so there is no estimate yet.',
                'Each platform needs a few days to learn. Change the budget in small steps.',
            ],
            ['Say the price in the ad. It keeps people away who would not buy.', 'A real photo from your own trip beats a stock picture.'],
            ['You can pause a campaign at any time from Marketing.'],
        ][step.value - 1],
);
const toggle = (key) => (form.channels = form.channels.includes(key) ? form.channels.filter((c) => c !== key) : [...form.channels, key]);
const flipQuestion = (key) =>
    (form.creative.ask = form.creative.ask.includes(key) ? form.creative.ask.filter((k) => k !== key) : [...form.creative.ask, key]);
const choseTap = ref(Boolean(first?.creative?.tap));
const setGoal = (goal) => ((form.goal = goal), choseTap.value || (form.creative.tap = tapFor[goal]));
const useTemplate = (key) => (
    (form.name = templates[key].start.name),
    Object.assign(
        form,
        mix({
            ...pick(form),
            ...templates[key].start,
            audience: { ...form.audience, groups: [], alike: [], without: [], ...templates[key].start.audience },
            creative: { ...form.creative, tap: tapFor[templates[key].start.goal], ...templates[key].start.creative },
        }),
    ),
    (form.channels = switchedOn(form.channels)),
    (gallery.value = false)
);
const gallery = ref(false);
const asking = ref(false);
const writing = ref(false);
async function write(search = false) {
    writing.value = true;
    try {
        const written = await postJson(route('marketing.write'), {
            destination: form.creative.destination,
            audience: [form.audience.age, ...form.audience.interests].join(', '),
            ...(search ? { for: 'search', from: form.audience.locations[0] } : {}),
        });
        Object.assign(form.creative, written);
    } catch (error) {
        notice(error.message, 'error');
    }
    writing.value = false;
}
async function upload(file) {
    try {
        const photo = await postForm(route('marketing.photo'), { photo: file });
        form.creative.photo = photo.path;
        photoUrl.value = photo.url;
    } catch (error) {
        notice(error.message, 'error');
    }
}
// Where each field lives, so an error opens the right step.
const homes = [
    [/^creative\.(destination|description|tags)/, 1],
    [/^creative/, 5],
    [/^audience/, 2],
    [/^channels/, 3],
    [/^(budget|starts|ends)/, 4],
    [/^status/, 6],
];
const home = (key) => homes.find(([pattern]) => pattern.test(key))?.[1] ?? 1;
const filled = (lines) => (lines ?? []).map((line) => line?.trim()).filter(Boolean);
function save(status) {
    form.status = status;
    saved.value = true;
    const options = {
        onError: (errors) => {
            saved.value = false;
            const found = Object.keys(errors)
                .filter((key) => key !== 'form')
                .map(home);
            if (found.length) step.value = Math.min(...found);
        },
    };
    const send = form.transform((data) => ({
        ...data,
        budget: data.budget || null,
        ends_on: data.ends_on || null,
        creative: { ...data.creative, headlines: filled(data.creative.headlines), texts: filled(data.creative.texts) },
    }));
    props.campaign ? send.patch(route('marketing.update', props.campaign.id), options) : send.post(route('marketing.store'), options);
}
const groupNames = (keys) => keys.map((key) => props.groups.find((group) => group.key === key)?.name).join(', ');
const review = computed(() =>
    [
        ['Campaign', form.name || 'No name yet'],
        ['Goal', form.goal],
        ['Place or offer', form.creative.destination],
        [
            'Who',
            [
                form.audience.locations.join(', '),
                form.audience.age.replace('-', ' to '),
                { all: 'everyone', women: 'women', men: 'men' }[form.audience.gender],
            ]
                .filter(Boolean)
                .join(', '),
        ],
        ['Only for', groupNames(form.audience.groups)],
        ['People like', groupNames(form.audience.alike)],
        ['Not shown to', groupNames(form.audience.without)],
        ['Languages', form.audience.languages.join(', ')],
        ['Interests', form.audience.interests.join(', ')],
        ['Channels', list(form.channels) || 'None chosen'],
        ['Budget', form.budget ? `${money(form.budget)} ${form.budget_kind === 'daily' ? 'a day' : 'in total'}` : 'Not set'],
        ['Dates', `${form.starts_on ? date(form.starts_on) : 'Not set'}${form.ends_on ? ` to ${date(form.ends_on)}` : ', no end date'}`],
        ['A tap opens', onlyGoogle.value ? taps.page.name : taps[form.creative.tap].name],
        ['Search words', onGoogle.value ? form.creative.keywords.join(', ') : ''],
        ['Expected leads', expected.value ? people(...expected.value) : 'Not known yet'],
    ].filter(([, v]) => v),
);
const canStart = computed(() => can('marketing', CHECK));
</script>

<template>
    <PageHead
        :title="campaign ? `Edit ${campaign.name}` : 'New campaign'"
        :sub="isPosted ? 'What can still change while the ad runs.' : 'Six short steps. Save it as a draft whenever you like.'"
        :back="{
            href: campaign ? route('marketing.show', campaign.id) : route('marketing.index'),
            label: campaign ? campaign.name : 'Marketing',
        }"
        ><button
            v-if="!campaign || campaign.status === 'draft'"
            type="button"
            class="btn btn-ghost"
            :disabled="form.processing"
            @click="save('draft')"
        >
            <Icon name="file" />Save as a draft
        </button></PageHead
    >

    <form v-if="isPosted" class="card max-w-2xl" @submit.prevent="save('active')">
        <p class="mb-4 rounded-2xl bg-soft px-4 py-3 text-[13px] text-ink2">
            This ad is in your ad account already. For the platform, new words, another photo or other people make a new ad.
            <Link :href="route('marketing.create', { like: campaign.id })" class="link">Make a similar one</Link> for that.
        </p>
        <div class="grid gap-4 sm:grid-cols-2">
            <Field v-slot="{ id }" label="Campaign name" class="sm:col-span-2" :error="err('name')"
                ><input :id="id" v-model="form.name" class="input" maxlength="120"
            /></Field>
            <Field
                v-slot="{ id }"
                :label="form.budget_kind === 'daily' ? 'Budget a day' : 'Total budget'"
                :error="err('budget')"
                :hint="shares > 1 ? 'Shared out between your ad accounts as before.' : ''"
                ><input :id="id" v-model="form.budget" type="number" min="1" step="any" class="input" :disabled="!canStart"
            /></Field>
            <Field v-slot="{ id }" label="End date" optional :error="err('ends_on')"
                ><input :id="id" v-model="form.ends_on" type="date" class="input" :min="today()" :disabled="!canStart"
            /></Field>
        </div>
        <p v-if="!canStart" class="hint mt-3">Someone with checker rights changes the budget and the end date.</p>
        <footer class="mt-6 flex justify-end border-t border-line pt-4">
            <button class="btn btn-cta" :disabled="form.processing">Save the changes</button>
        </footer>
    </form>

    <template v-else>
        <ol ref="bar" class="card mb-4 flex gap-1 overflow-x-auto !p-2">
            <li v-for="([title, text], i) in steps" :key="title" class="min-w-fit flex-1">
                <button
                    type="button"
                    class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-left"
                    :class="step === i + 1 ? 'bg-g50' : 'hover:bg-soft'"
                    :aria-current="step === i + 1 ? 'step' : undefined"
                    @click="step = i + 1"
                >
                    <span
                        class="flex size-7 shrink-0 items-center justify-center rounded-full text-[12px] font-bold"
                        :class="step > i + 1 ? 'bg-g500 text-white' : step === i + 1 ? 'bg-g700 text-white' : 'bg-soft text-ink3'"
                        ><Icon v-if="step > i + 1" name="check" :size="14" /><template v-else>{{ i + 1 }}</template></span
                    ><span class="whitespace-nowrap"
                        ><b class="block text-[12.5px]">{{ title }}</b
                        ><span class="hint">{{ text }}</span></span
                    >
                </button>
            </li>
        </ol>

        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_330px]">
            <form class="card" @submit.prevent="step < 6 ? step++ : save(canStart ? 'active' : 'draft')">
                <div v-if="step === 1" class="flex flex-col gap-4">
                    <Field v-slot="{ id }" label="Campaign name" :error="err('name')"
                        ><input :id="id" v-model="form.name" class="input" maxlength="120" placeholder="Bhutan in October, Kolkata"
                    /></Field>
                    <Field label="What do you want from it" :error="err('goal')"
                        ><div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            <button
                                v-for="(icon, goal) in {
                                    Leads: 'user-plus',
                                    Traffic: 'arrow-up-right',
                                    Engagement: 'star',
                                    Bookings: 'briefcase',
                                }"
                                :key="goal"
                                type="button"
                                class="flex flex-col items-center gap-1.5 rounded-2xl border px-3 py-4 text-[13px] font-medium"
                                :class="form.goal === goal ? 'border-g500 bg-g50 text-brand' : 'border-line hover:bg-soft'"
                                :aria-pressed="form.goal === goal"
                                @click="setGoal(goal)"
                            >
                                <Icon :name="icon" :size="21" />{{ goal }}
                            </button>
                        </div></Field
                    >
                    <Field v-slot="{ id }" label="Place or offer" :error="err('creative.destination')"
                        ><input
                            :id="id"
                            v-model="form.creative.destination"
                            class="input"
                            list="places"
                            maxlength="120"
                            placeholder="Bhutan" /><datalist id="places"><option v-for="d in destinations" :key="d" :value="d" /></datalist
                    ></Field>
                    <Field v-slot="{ id }" label="Short description" optional :hint="`${(form.creative.description ?? '').length} of 150`">
                        <textarea :id="id" v-model="form.creative.description" class="input" rows="2" maxlength="150" />
                    </Field>
                    <Field label="Tags" optional><TagInput v-model="form.creative.tags" /></Field>
                </div>

                <div v-else-if="step === 2" class="grid gap-4 sm:grid-cols-2">
                    <Field
                        label="Cities, states or countries"
                        class="sm:col-span-2"
                        :error="err('audience.locations')"
                        hint="Leave it empty for the whole country."
                        ><TagInput v-model="form.audience.locations" :max="25"
                    /></Field>
                    <Field label="Age"
                        ><div class="flex items-center gap-2">
                            <select
                                class="input"
                                aria-label="Youngest"
                                :value="form.audience.age.split('-')[0]"
                                @change="form.audience.age = `${$event.target.value}-${form.audience.age.split('-')[1]}`"
                            >
                                <option v-for="a in [18, 22, 25, 28, 30, 35, 40]" :key="a">{{ a }}</option></select
                            >to<select
                                class="input"
                                aria-label="Oldest"
                                :value="form.audience.age.split('-')[1]"
                                @change="form.audience.age = `${form.audience.age.split('-')[0]}-${$event.target.value}`"
                            >
                                <option v-for="a in [38, 45, 50, 55, 60, 65]" :key="a">{{ a }}</option>
                            </select>
                        </div></Field
                    >
                    <Field label="Who"
                        ><div class="seg !shadow-none ring-1 ring-line">
                            <button
                                v-for="(label, key) in { all: 'Everyone', women: 'Women', men: 'Men' }"
                                :key="key"
                                type="button"
                                :class="{ on: form.audience.gender === key }"
                                @click="form.audience.gender = key"
                            >
                                {{ label }}
                            </button>
                        </div></Field
                    >
                    <Field label="Languages" class="sm:col-span-2"><TagInput v-model="form.audience.languages" /></Field>
                    <Field label="Interests" class="sm:col-span-2" hint="For Facebook and Instagram. Google goes by what people search for."
                        ><TagInput v-model="form.audience.interests"
                    /></Field>
                    <fieldset class="flex flex-col gap-4 border-t border-line pt-4 sm:col-span-2">
                        <legend class="sr-only">Your own travellers</legend>
                        <div>
                            <h2 class="h3">Your own travellers</h2>
                            <p class="hint">
                                These groups come from your leads and trips.
                                <template v-if="groupsAreOff"
                                    >To use them, switch on "Keep my groups of travellers there" in
                                    <Link v-if="can('settings')" :href="route('settings.show', 'marketing')" class="link"
                                        >Settings, Marketing</Link
                                    ><template v-else>Settings, Marketing</template>.</template
                                >
                            </p>
                        </div>
                        <Field label="Show it only to" optional :error="err('audience.groups')"
                            ><GroupPicker v-model="form.audience.groups" :groups="groups"
                        /></Field>
                        <Field
                            label="Find new people like"
                            optional
                            :error="err('audience.alike')"
                            hint="On Facebook and Instagram. Google finds similar people by itself."
                            ><GroupPicker v-model="form.audience.alike" :groups="groups"
                        /></Field>
                        <Field label="Do not show it to" optional :error="err('audience.without')"
                            ><GroupPicker v-model="form.audience.without" :groups="groups"
                        /></Field>
                    </fieldset>
                </div>

                <div v-else-if="step === 3">
                    <p class="sub mb-3">Tick every place this ad runs. The first one is where its numbers are shown.</p>
                    <p v-if="err('channels')" class="error mb-2">{{ err('channels') }}</p>
                    <button
                        v-for="[key, label] in offered"
                        :key="key"
                        type="button"
                        class="mb-2 flex w-full items-center gap-3.5 rounded-2xl border px-4 py-3 text-left"
                        :class="form.channels.includes(key) ? 'border-g500 bg-g50' : 'border-line hover:bg-soft'"
                        role="checkbox"
                        :aria-checked="form.channels.includes(key)"
                        @click="toggle(key)"
                    >
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-card shadow-sm"
                            ><Icon :name="names[key].icon" :size="20" /></span
                        ><span class="min-w-0 flex-1"
                            ><b class="flex flex-wrap items-center gap-x-2 gap-y-1 text-[13.5px]"
                                >{{ label }}<Badge v-if="form.channels[0] === key" tone="green">Main</Badge
                                ><Badge :tone="poster(key).tone">{{ poster(key).label }}</Badge></b
                            ><span class="hint"
                                >{{ names[key].why }}{{ costs[key] ? `. A lead cost ${money(Math.round(costs[key]))} lately` : '' }}</span
                            ></span
                        ><span
                            class="flex size-6 shrink-0 items-center justify-center rounded-lg"
                            :class="form.channels.includes(key) ? 'bg-g500 text-white' : 'ring-1 ring-line'"
                            ><Icon v-if="form.channels.includes(key)" name="check" :size="15"
                        /></span>
                    </button>
                    <p class="hint mt-1">
                        Connect your ad accounts and switch on other platforms in
                        <Link v-if="can('settings')" :href="route('settings.show', 'marketing')" class="link">Settings, Marketing</Link
                        ><template v-else>Settings, Marketing</template>.
                    </p>
                </div>

                <div v-else-if="step === 4" class="grid gap-4 sm:grid-cols-2">
                    <Field label="Budget"
                        ><div class="seg !shadow-none ring-1 ring-line">
                            <button type="button" :class="{ on: form.budget_kind === 'daily' }" @click="form.budget_kind = 'daily'">
                                Each day</button
                            ><button type="button" :class="{ on: form.budget_kind === 'total' }" @click="form.budget_kind = 'total'">
                                In total
                            </button>
                        </div></Field
                    >
                    <Field
                        v-slot="{ id }"
                        :label="form.budget_kind === 'daily' ? 'Amount a day' : 'Total amount'"
                        :error="err('budget')"
                        :hint="shares > 1 && form.budget ? `Shared equally: ${money(form.budget / shares)} for each ad account.` : ''"
                        ><input :id="id" v-model="form.budget" type="number" min="1" step="any" class="input"
                    /></Field>
                    <Field v-slot="{ id }" label="Start date" :error="err('starts_on')"
                        ><input :id="id" v-model="form.starts_on" type="date" class="input"
                    /></Field>
                    <Field v-slot="{ id }" label="End date" :optional="form.budget_kind === 'daily'" :error="err('ends_on')"
                        ><input :id="id" v-model="form.ends_on" type="date" class="input" :min="form.starts_on"
                    /></Field>
                    <div class="panel">
                        <p class="hint">Expected leads</p>
                        <p class="text-[19px] font-semibold">{{ expected ? people(...expected) : 'Not known yet' }}</p>
                        <p class="hint">
                            {{
                                expected
                                    ? `from ${money(spend)}${form.budget_kind === 'daily' && !form.ends_on ? ' over 30 days' : ''} and what leads cost you lately. Not a promise.`
                                    : 'You need a few weeks of leads on these channels first.'
                            }}
                        </p>
                    </div>
                    <div class="panel">
                        <p class="hint">Safety rule</p>
                        <p class="font-semibold">Pauses by itself when a lead costs more than {{ money(limits.cost_per_lead) }}</p>
                        <Link :href="route('marketing.index', { view: 'rules' })" class="link text-[12px]">Change it in Rules</Link>
                    </div>
                </div>

                <div v-else-if="step === 5" class="flex flex-col gap-4">
                    <template v-if="!onlyGoogle">
                        <h2 v-if="onGoogle" class="h3">The ad with a photo</h2>
                        <Field
                            v-slot="{ id }"
                            label="Headline"
                            :error="err('creative.headline')"
                            :hint="`${(form.creative.headline ?? '').length} of 80`"
                            ><input
                                :id="id"
                                v-model="form.creative.headline"
                                class="input"
                                maxlength="80"
                                placeholder="Bhutan in 6 days, from ₹48,000"
                        /></Field>
                        <Field v-slot="{ id }" label="Text" :error="err('creative.text')">
                            <textarea :id="id" v-model="form.creative.text" class="input" rows="4" maxlength="600" /><button
                                type="button"
                                class="btn btn-soft btn-sm mt-2"
                                :disabled="writing"
                                @click="write()"
                            >
                                <Icon name="sparkles" :size="14" />{{ writing ? 'Writing…' : 'Write it for me' }}
                            </button></Field
                        >
                        <Field
                            label="Photo"
                            :optional="!onMeta"
                            :error="err('creative.photo')"
                            hint="A square photo of 1080 by 1080 or larger looks best."
                            ><FileButton accept="image/jpeg,image/png,image/webp" class="btn btn-ghost" @pick="upload"
                                ><Icon name="photo" :size="15" />{{ photoUrl ? 'Change the photo' : 'Add a photo' }}</FileButton
                            ></Field
                        >
                        <Field label="What opens when they tap it" :error="err('creative.tap')"
                            ><div class="grid gap-2 sm:grid-cols-2">
                                <button
                                    v-for="(tap, key) in taps"
                                    :key="key"
                                    type="button"
                                    class="flex items-start gap-3 rounded-2xl border px-3.5 py-3 text-left"
                                    :class="form.creative.tap === key ? 'border-g500 bg-g50' : 'border-line hover:bg-soft'"
                                    :aria-pressed="form.creative.tap === key"
                                    @click="((form.creative.tap = key), (choseTap = true))"
                                >
                                    <Icon :name="tap.icon" :size="19" class="mt-0.5 shrink-0" /><span
                                        ><b class="block text-[13px]">{{ tap.name }}</b
                                        ><span class="hint">{{ tap.text }}</span></span
                                    >
                                </button>
                            </div></Field
                        >
                        <p v-if="form.creative.tap === 'form' && !hasPrivacyPage" class="hint">
                            A form needs the link to your privacy page. Add it in
                            <Link v-if="can('settings')" :href="route('settings.show', 'ads')" class="link">Settings, New leads</Link
                            ><template v-else>Settings, New leads</template>.
                        </p>
                        <Field
                            v-if="['whatsapp', 'messenger'].includes(form.creative.tap)"
                            v-slot="{ id }"
                            label="First message"
                            :error="err('creative.first_message')"
                            hint="It is typed for them already when the chat opens."
                            ><input :id="id" v-model="form.creative.first_message" class="input" maxlength="300"
                        /></Field>
                    </template>
                    <template v-if="onGoogle">
                        <div :class="!onlyGoogle && 'border-t border-line pt-4'">
                            <h2 class="h3">The ad in Google search</h2>
                            <p class="hint">It opens your enquiry page.</p>
                            <button type="button" class="btn btn-soft btn-sm mt-2" :disabled="writing" @click="write(true)">
                                <Icon name="sparkles" :size="14" />{{ writing ? 'Writing…' : 'Write it for me' }}
                            </button>
                        </div>
                        <Field
                            label="What people search for"
                            :error="err('creative.keywords')"
                            hint="Two to four words each. Press Enter after each one."
                            ><TagInput v-model="form.creative.keywords" :max="20" placeholder="Bhutan tour package"
                        /></Field>
                        <Field label="Headlines" :error="err('creative.headlines')" hint="At least 3. Google shows two or three at a time."
                            ><LineList v-model="form.creative.headlines" label="Headline" :longest="30" :least="3" :most="15"
                        /></Field>
                        <Field label="Lines of text" :error="err('creative.texts')" hint="At least 2."
                            ><LineList v-model="form.creative.texts" label="Line" :longest="90" :least="2" :most="4"
                        /></Field>
                    </template>
                    <div class="grid gap-4 border-t border-line pt-4 sm:grid-cols-2">
                        <Field
                            v-if="form.creative.tap === 'form' || form.creative.tap === 'page' || onlyGoogle"
                            v-slot="{ id }"
                            label="Button"
                            ><select :id="id" v-model="form.creative.cta" class="input">
                                <option v-for="c in [...new Set([...buttons, form.creative.cta])]" :key="c">{{ c }}</option>
                            </select></Field
                        >
                        <Field
                            v-if="form.creative.tap === 'form'"
                            label="What the form asks"
                            class="sm:col-span-2"
                            :error="err('creative.ask')"
                            hint="Name and phone number are always asked. Fewer questions bring more leads."
                            ><div class="flex flex-wrap gap-1.5">
                                <button
                                    v-for="(label, key) in questions"
                                    :key="key"
                                    type="button"
                                    class="chip"
                                    :class="{ on: form.creative.ask.includes(key) }"
                                    :aria-pressed="form.creative.ask.includes(key)"
                                    @click="flipQuestion(key)"
                                >
                                    {{ label }}
                                </button>
                            </div></Field
                        >
                    </div>
                </div>

                <div v-else>
                    <p v-if="err('status')" class="error mb-3">{{ err('status') }}</p>
                    <ul class="rows text-[13px]">
                        <li v-for="[label, value] in review" :key="label">
                            <span class="shrink-0 text-ink3">{{ label }}</span><b class="max-w-[65%] text-right font-medium">{{ value }}</b>
                        </li>
                    </ul>
                    <p v-if="posted.length" class="mt-4 rounded-2xl bg-g50 px-4 py-3 text-[13px] text-ink2">
                        <b>TravelSetu posts it on {{ list(posted) }}.</b>
                        {{
                            posted.some((key) => accountFor(key).status !== 'sandbox')
                                ? 'The platform checks the ad first. After that it shows and costs money. Leads and cost come in here by themselves.'
                                : 'You are practising, so nothing is really posted and nothing is paid.'
                        }}
                    </p>
                    <p v-if="byHand.length" class="mt-3 rounded-2xl bg-amber-bg px-4 py-3 text-[13px] text-amber">
                        <b
                            >{{ byHand.every(isFree) ? 'You share this one yourself' : 'You post this one yourself' }}:
                            {{ list(byHand) }}.</b
                        >
                        Use the link of the campaign there, and every lead from it is counted here.
                        <template v-if="byHand.some((key) => accountOf[key])"
                            >Or connect your ad account in Settings, Marketing, and TravelSetu posts it for you.</template
                        >
                    </p>
                </div>
                <footer class="mt-6 flex items-center justify-between border-t border-line pt-4">
                    <button type="button" class="btn btn-ghost" :disabled="step === 1" @click="step--">
                        <Icon name="arrow-left" :size="15" />Back</button
                    ><button class="btn btn-cta" :disabled="form.processing">
                        {{
                            step < 6
                                ? `Next: ${steps[step][0]}`
                                : campaign && campaign.status !== 'draft'
                                  ? 'Save the changes'
                                  : canStart
                                    ? 'Start the campaign'
                                    : 'Save it for a checker to start'
                        }}<Icon v-if="step < 6" name="arrow-right" :size="15" />
                    </button>
                </footer>
            </form>
            <aside class="flex flex-col gap-4">
                <AdPreview v-if="step >= 5" :creative="form.creative" :channels="form.channels" :photo="photoUrl" />
                <section class="card">
                    <h2 class="h3 mb-2">Good to know</h2>
                    <ul class="flex flex-col gap-2 text-[12.5px] text-ink2">
                        <li v-for="tip in tips" :key="tip" class="flex gap-2">
                            <Icon name="circle-check" :size="15" class="mt-0.5 shrink-0 text-g500" />{{ tip }}
                        </li>
                    </ul>
                    <button type="button" class="btn btn-ghost btn-sm mt-3 w-full" @click="asking = true">
                        <Icon name="help-circle" :size="14" />Common questions
                    </button>
                </section>
                <section v-if="!campaign" class="card">
                    <header class="mb-1 flex items-center justify-between">
                        <h2 class="h3">Start from an idea</h2>
                        <button type="button" class="link text-[12px]" @click="gallery = true">See all</button>
                    </header>
                    <button
                        v-for="key in ['package', 'search', 'retarget']"
                        :key="key"
                        type="button"
                        class="flex w-full items-center gap-3 border-t border-line py-2.5 text-left first-of-type:border-0 hover:text-brand"
                        @click="useTemplate(key)"
                    >
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-g100 text-brand"
                            ><Icon :name="templates[key].icon" :size="17" /></span
                        ><span
                            ><b class="block text-[13px]">{{ templates[key].name }}</b
                            ><span class="hint">{{ templates[key].text }}</span></span
                        >
                    </button>
                </section>
            </aside>
        </div>
    </template>
    <Modal v-model:open="gallery" title="Campaign ideas" sub="Pick one to start from. You can change everything."
        ><div class="grid gap-2.5 sm:grid-cols-2">
            <button
                v-for="(t, key) in templates"
                :key="key"
                type="button"
                class="rounded-2xl border border-line p-4 text-left hover:border-g400 hover:bg-soft"
                @click="useTemplate(key)"
            >
                <span class="mb-2 flex size-9 items-center justify-center rounded-xl bg-g100 text-brand"
                    ><Icon :name="t.icon" :size="17" /></span
                ><b class="block text-[13px]">{{ t.name }}</b
                ><span class="hint">{{ t.text }}</span>
            </button>
        </div></Modal
    >
    <Modal v-model:open="asking" title="Common questions"
        ><dl class="flex flex-col gap-4 text-[13px]">
            <div v-for="[q, a] in help" :key="q">
                <dt class="font-semibold">{{ q }}</dt>
                <dd class="text-ink2">{{ a }}</dd>
            </div>
        </dl></Modal
    >
</template>
