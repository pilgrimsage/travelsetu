<script setup>
import { Head, Link } from '@inertiajs/vue3';
import { ref } from 'vue';
import { money, plural } from '@/lib/format';

const props = defineProps({
    plans: { type: Array, required: true },
    trialDays: { type: Number, required: true },
    taxPercent: { type: Number, default: 0 },
    legal: { type: Object, default: () => ({}) },
    email: { type: String, default: null },
});

const yearly = ref(false);
const price = (plan) => (yearly.value ? plan.price_yearly / 12 : plan.price_monthly);
const best = props.plans[1]?.code;

/** One enquiry, as it runs through the product. */
const story = [
    {
        at: '11:42 PM',
        icon: 'brand-instagram',
        title: 'Priya asks about Bhutan',
        text: '“Hi, 2 people in May, how much for 5 nights?”',
        tone: 'coral',
    },
    {
        at: '11:42 PM',
        icon: 'sparkles',
        title: 'Your AI answers in her language',
        text: 'It asks for the date and the hotel class, and never makes up a price.',
        tone: 'purple',
    },
    {
        at: '9:20 AM',
        icon: 'route',
        title: 'You send the plan',
        text: 'Magical Bhutan, 5 nights. Priced from your own list.',
        tone: 'blue',
    },
    { at: '9:51 AM', icon: 'check', title: 'She approves it on her phone', text: 'Her name and the time are saved.', tone: 'green' },
    {
        at: '10:05 AM',
        icon: 'credit-card',
        title: 'The advance is in',
        text: 'The trip, its checklist and the voucher are ready.',
        tone: 'green',
    },
];
const steps = [
    {
        icon: 'inbox',
        title: 'Win the enquiry',
        items: [
            'WhatsApp, Instagram, Facebook, email and your website in one inbox',
            'AI drafts or sends the first reply, and hands over when a person is needed',
            'Follow-ups go out on time and stop when they answer',
        ],
    },
    {
        icon: 'map-pin',
        title: 'Plan the trip',
        items: [
            'Itineraries from your own templates in minutes',
            'Prices, seasons and hotel classes from one list',
            'A link and a PDF that open on every phone',
        ],
    },
    {
        icon: 'briefcase',
        title: 'Run the booking',
        items: [
            'Hotels, cars, permits and flights on one checklist',
            'Passports and IDs collected from the traveller, name and expiry checked',
            'A travel pack that can’t be sent while something is missing',
        ],
    },
    {
        icon: 'credit-card',
        title: 'Get paid',
        items: [
            'Payment links with your terms, agreed before any money moves',
            'GST invoices, vouchers and receipts',
            'Profit on every trip, seen only by those you allow',
        ],
    },
    {
        icon: 'heart',
        title: 'Bring them back',
        items: [
            'Reviews, birthdays and anniversaries handled for you',
            'Unhappy travellers reach the owner first, in private',
            'Referral links that show who sent whom',
        ],
    },
    {
        icon: 'chart-bar',
        title: 'Know your numbers',
        items: ['What an ad costs and what it earns', 'Which steps lose people, and why', 'What waits today, for you and for each person'],
    },
];
const care = [
    ['shield-check', 'Each agency on its own', 'Your data is locked to your agency inside the database itself, not only on the screen.'],
    ['users', 'You decide who sees what', 'Give each person view, work or approve rights on every page.'],
    ['lock', 'Safer sign-in', 'Two-step sign-in, a list of open sessions, and a password check before bank details change.'],
    ['download', 'Your data stays yours', 'Take your leads and customers out as Excel files whenever you like.'],
];
const questions = [
    [
        'What do I need to start?',
        'An email address. You can try every part with sample connections first, and link your own WhatsApp, email and payment accounts when you are ready.',
    ],
    [
        'Does the AI talk to my travellers alone?',
        'Only if you let it. You choose for each channel: off, drafts that you approve, or replies on its own. It takes prices only from your list and calls a person when it is not sure.',
    ],
    ['Can I bring my old leads?', 'Yes. Upload an Excel or CSV file, match the columns once and the same person is never added twice.'],
    [
        `What happens after ${props.trialDays} days?`,
        'You pick a plan or stop. Your data stays for you to download, and nothing is charged without your click.',
    ],
    ['Can I change the plan later?', 'Any time. A bigger plan starts right away and a smaller one from your next bill.'],
];
</script>

<template>
    <Head title="CRM for travel agencies"
        ><meta name="description" content="Enquiries, itineraries, bookings, documents and payments for travel agencies, in one place."
    /></Head>
    <div class="bg-card text-[15.5px] text-ink2">
        <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:bg-card focus:p-3">Skip to the page</a>
        <div class="bg-linear-160 from-g700 via-g800 to-g900 text-white">
            <header class="mx-auto flex max-w-[1140px] items-center gap-6 px-5 py-5">
                <Link href="/" class="flex items-center gap-2.5"
                    ><span class="flex size-9 items-center justify-center rounded-xl bg-white/15"><Icon name="logo" :size="20" /></span
                    ><span class="font-serif text-[25px]">TravelSetu</span></Link
                >
                <nav class="ml-6 hidden gap-6 text-[14.5px] text-g200 md:flex" aria-label="Sections">
                    <a href="#how" class="hover:text-white">What it does</a><a href="#prices" class="hover:text-white">Prices</a
                    ><a href="#questions" class="hover:text-white">Questions</a>
                </nav>
                <div class="ml-auto flex items-center gap-2">
                    <Link :href="route('login')" class="btn text-white hover:bg-white/10">Sign in</Link
                    ><Link :href="route('register')" class="btn bg-white text-g800 hover:bg-g50 max-sm:hidden">Start free</Link>
                </div>
            </header>
            <div
                id="main"
                class="mx-auto grid max-w-[1140px] items-center gap-12 px-5 pt-12 pb-20 lg:grid-cols-[1.05fr_1fr] lg:pt-16 lg:pb-28"
            >
                <div>
                    <h1 class="font-serif text-[46px] leading-[1.03] text-balance sm:text-[64px]">From first message to happy traveller</h1>
                    <p class="mt-5 max-w-[34em] text-[17.5px] leading-relaxed text-g200">
                        TravelSetu is one place for a travel agency’s enquiries, itineraries, bookings, documents and payments. It answers
                        at midnight, chases what is missing and tells you what to do next.
                    </p>
                    <div class="mt-8 flex flex-wrap items-center gap-3">
                        <Link :href="route('register')" class="btn btn-cta btn-lg px-7">Try it free for {{ trialDays }} days</Link
                        ><a href="#how" class="btn btn-lg text-white hover:bg-white/10">See what it does</a>
                    </div>
                    <p class="mt-3 text-[13.5px] text-g200">No card needed.</p>
                </div>
                <figure class="rounded-[26px] bg-card p-5 text-ink shadow-lg sm:p-6">
                    <figcaption class="flex items-center gap-3 border-b border-line pb-4">
                        <span class="tone-coral flex size-11 items-center justify-center rounded-full font-semibold">PN</span
                        ><span><b class="block text-[15px]">Priya N.</b><span class="hint">Bhutan, May, 2 adults</span></span
                        ><span class="badge tone-green ml-auto">Won</span>
                    </figcaption>
                    <ol class="mt-1">
                        <li v-for="(row, i) in story" :key="i" class="relative flex gap-3.5 pt-4">
                            <span
                                v-if="i < story.length - 1"
                                class="absolute top-[52px] bottom-[-14px] left-[17px] w-px bg-line"
                                aria-hidden="true"
                            />
                            <span class="relative flex size-9 shrink-0 items-center justify-center rounded-xl" :class="`tone-${row.tone}`"
                                ><Icon :name="row.icon" :size="18"
                            /></span>
                            <span class="min-w-0 flex-1"
                                ><span class="flex items-baseline justify-between gap-3"
                                    ><b class="text-[14px]">{{ row.title }}</b
                                    ><span class="hint num shrink-0">{{ row.at }}</span></span
                                ><span class="block text-[13.5px] text-ink3">{{ row.text }}</span></span
                            >
                        </li>
                    </ol>
                </figure>
            </div>
        </div>

        <section id="how" class="mx-auto max-w-[1140px] scroll-mt-6 px-5 py-20">
            <h2 class="max-w-[18em] font-serif text-[38px] leading-[1.08] text-balance text-ink sm:text-[46px]">
                Everything a trip goes through, in the order it happens
            </h2>
            <div class="mt-12 grid gap-x-10 gap-y-12 sm:grid-cols-2 lg:grid-cols-3">
                <div v-for="step in steps" :key="step.title">
                    <span class="flex size-11 items-center justify-center rounded-2xl bg-g50 text-brand"
                        ><Icon :name="step.icon" :size="22"
                    /></span>
                    <h3 class="mt-4 text-[19px] font-semibold text-ink">{{ step.title }}</h3>
                    <ul class="mt-2.5 flex flex-col gap-2">
                        <li v-for="item in step.items" :key="item" class="flex gap-2.5">
                            <Icon name="check" :size="17" class="mt-1 shrink-0 text-g500" />{{ item }}
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <section class="bg-page">
            <div class="mx-auto grid max-w-[1140px] gap-x-12 gap-y-10 px-5 py-20 lg:grid-cols-[1fr_1.7fr]">
                <h2 class="font-serif text-[38px] leading-[1.08] text-balance text-ink">Travellers trust you with their passports</h2>
                <dl class="grid gap-x-10 gap-y-8 sm:grid-cols-2">
                    <div v-for="[icon, title, text] in care" :key="title" class="flex gap-3.5">
                        <Icon :name="icon" :size="23" class="mt-0.5 shrink-0 text-g500" />
                        <div>
                            <dt class="font-semibold text-ink">{{ title }}</dt>
                            <dd class="mt-1">{{ text }}</dd>
                        </div>
                    </div>
                </dl>
            </div>
        </section>

        <section id="prices" class="mx-auto max-w-[1140px] scroll-mt-6 px-5 py-20">
            <div class="flex flex-wrap items-end justify-between gap-5">
                <h2 class="font-serif text-[38px] leading-[1.08] text-ink sm:text-[46px]">Prices</h2>
                <div class="seg [--row:var(--soft)]" role="group" aria-label="How you pay">
                    <button type="button" :class="{ on: !yearly }" :aria-pressed="!yearly" @click="yearly = false">Pay monthly</button
                    ><button type="button" :class="{ on: yearly }" :aria-pressed="yearly" @click="yearly = true">
                        Pay yearly, 2 months free
                    </button>
                </div>
            </div>
            <div class="mt-8 grid gap-5 lg:grid-cols-3">
                <article
                    v-for="plan in plans"
                    :key="plan.code"
                    class="flex flex-col rounded-3xl border p-7"
                    :class="plan.code === best ? 'border-g500 bg-g50' : 'border-line'"
                >
                    <h3 class="flex items-center gap-2 text-[19px] font-semibold text-ink">
                        {{ plan.name }}<span v-if="plan.code === best" class="badge tone-green">A good place to start</span>
                    </h3>
                    <p class="mt-1 min-h-12">{{ plan.tagline }}</p>
                    <p class="mt-3 text-ink">
                        <b class="num text-[36px] font-semibold">{{ money(Math.round(price(plan)), plan.currency) }}</b> a month
                    </p>
                    <p class="hint">
                        {{ yearly ? `${money(plan.price_yearly, plan.currency)} once a year` : 'Billed every month'
                        }}{{ taxPercent ? `, plus ${taxPercent}% GST` : '' }}
                    </p>
                    <ul class="mt-5 mb-7 flex flex-col gap-2">
                        <li v-for="item in plan.highlights" :key="item" class="flex gap-2.5">
                            <Icon name="check" :size="17" class="mt-1 shrink-0 text-g500" />{{ item }}
                        </li>
                    </ul>
                    <Link
                        :href="route('register', { plan: plan.code })"
                        class="btn btn-lg mt-auto"
                        :class="plan.code === best ? 'btn-cta' : 'btn-ghost'"
                        >Try {{ plan.name }}</Link
                    >
                </article>
            </div>
            <p class="mt-5 text-center text-[14px] text-ink3">
                Every plan starts with {{ plural(trialDays, 'free day') }} of everything. Fees of WhatsApp, your payment company and your AI
                provider are paid to them.
            </p>
        </section>

        <section id="questions" class="bg-page">
            <div class="mx-auto grid max-w-[1140px] scroll-mt-6 gap-x-12 gap-y-8 px-5 py-20 lg:grid-cols-[1fr_1.7fr]">
                <h2 class="font-serif text-[38px] leading-[1.08] text-ink">Questions</h2>
                <div class="divide-y divide-line border-y border-line">
                    <details v-for="[question, answer] in questions" :key="question" class="group py-4">
                        <summary
                            class="flex items-center justify-between gap-4 text-[17px] font-medium text-ink [&::-webkit-details-marker]:hidden"
                        >
                            {{ question
                            }}<Icon name="chevron-down" :size="19" class="shrink-0 text-mut transition-transform group-open:rotate-180" />
                        </summary>
                        <p class="mt-2.5 max-w-[44em]">{{ answer }}</p>
                    </details>
                </div>
            </div>
        </section>

        <section class="bg-linear-160 from-g700 to-g900 px-5 py-20 text-center text-white">
            <h2 class="mx-auto max-w-[16em] font-serif text-[38px] leading-[1.08] text-balance sm:text-[46px]">
                The next enquiry may come tonight
            </h2>
            <Link :href="route('register')" class="btn btn-cta btn-lg mt-7 px-7">Try it free for {{ trialDays }} days</Link>
        </section>

        <footer class="bg-g900 px-5 py-8 text-[13.5px] text-g200">
            <div class="mx-auto flex max-w-[1140px] flex-wrap items-center gap-x-6 gap-y-2">
                <span class="mr-auto">TravelSetu, made for travel agencies</span
                ><a v-if="legal.terms" :href="legal.terms" class="hover:text-white">Terms</a
                ><a v-if="legal.privacy" :href="legal.privacy" class="hover:text-white">Privacy</a
                ><a v-if="email" :href="`mailto:${email}`" class="hover:text-white">{{ email }}</a
                ><Link :href="route('login')" class="hover:text-white">Sign in</Link>
            </div>
        </footer>
    </div>
</template>
