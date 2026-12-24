<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import HBars from '@/components/charts/HBars.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Empty from '@/components/ui/Empty.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Pager from '@/components/ui/Pager.vue';
import Stars from '@/components/ui/Stars.vue';
import Stat from '@/components/ui/Stat.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { ago, date, number, plural } from '@/lib/format';
import { postJson } from '@/lib/http';
import { notice } from '@/lib/notice';
import { setQuery } from '@/lib/query';

const props = defineProps({
    show: String,
    numbers: Object,
    tabCounts: Object,
    spread: Object,
    reviews: Object,
    waiting: Array,
    groups: Array,
});
const maker = can('feedback', MAKE);
const checker = can('feedback', CHECK);
const tabs = { all: 'All', reply: 'Waiting for your reply', five: 'Five stars', private: 'Only you see it' };
const spread = computed(() => [5, 4, 3, 2, 1].map((n) => ({ label: plural(n, 'star'), value: props.spread[n] ?? 0 })));

const asking = ref(false);
const picked = ref([]);
function openAsk() {
    picked.value = props.waiting.filter((t) => t.reachable).map((t) => t.id);
    asking.value = true;
}
const send = () =>
    router.post(route('feedback.request'), { trip_ids: picked.value }, { preserveScroll: true, onSuccess: () => (asking.value = false) });

const reply = reactive({ open: false, review: null, text: '', busy: false });
function answer(review) {
    Object.assign(reply, { open: true, review, text: review.reply ?? '', busy: false });
    if (!review.reply) write();
}
async function write() {
    reply.busy = true;
    try {
        reply.text = (await postJson(route('feedback.draft', reply.review.id))).text;
    } catch (error) {
        notice(error.message, 'error');
    }
    reply.busy = false;
}
const post = () =>
    router.post(
        route('feedback.reply', reply.review.id),
        { text: reply.text },
        { preserveScroll: true, onSuccess: () => (reply.open = false) },
    );
const refer = (review) => router.post(route('feedback.referral', review.customer.id), {}, { preserveScroll: true });
const referrals = { asked: 'Asked for a friend', received: 'Sent a friend', booked: 'A friend booked' };
</script>

<template>
    <PageHead title="Feedback" sub="Ask how it was, answer every review, and let happy travellers bring the next ones.">
        <button v-if="maker" type="button" class="btn btn-cta" :disabled="!waiting.length" @click="openAsk">
            <Icon name="send" />Ask for reviews<span v-if="waiting.length" class="num rounded-full bg-white/25 px-1.5 text-[11px]">{{
                waiting.length
            }}</span>
        </button>
    </PageHead>
    <div class="mb-4 grid grid-cols-2 gap-2.5 lg:grid-cols-4">
        <Stat
            label="Average rating"
            :value="numbers.average ?? 'None yet'"
            :text="`from ${plural(numbers.total, 'review')}`"
            icon="star"
            tone="amber"
        />
        <Stat
            label="Would recommend you"
            :value="numbers.recommend === null ? 'None yet' : `${numbers.recommend}%`"
            text="of everyone who answered"
            icon="thumb-up"
            tone="green"
        />
        <Stat
            label="Friends they sent"
            :value="number(numbers.referrals)"
            :text="`${plural(numbers.referral_bookings, 'booking')} from them`"
            icon="users"
            tone="purple"
        />
        <Stat
            label="Booked you again"
            :value="numbers.repeat === null ? 'None yet' : `${numbers.repeat}%`"
            :text="`of ${plural(numbers.customers, 'customer')}`"
            icon="repeat"
            tone="blue"
        />
    </div>

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_320px]">
        <div class="min-w-0">
            <div class="mb-3 flex flex-wrap gap-1.5" role="group" aria-label="Which reviews">
                <button
                    v-for="(label, key) in tabs"
                    :key="key"
                    type="button"
                    class="chip"
                    :class="{ on: show === key }"
                    @click="setQuery({ show: key === 'all' ? null : key })"
                >
                    {{ label }}<span class="num opacity-60">{{ tabCounts[key] }}</span>
                </button>
            </div>
            <section v-if="!reviews.data.length" class="card">
                <Empty
                    icon="star"
                    title="No reviews here"
                    :text="
                        show === 'reply'
                            ? 'Every review has your answer. Well done.'
                            : 'Ask travellers in the first week after they come home.'
                    "
                />
            </section>
            <div class="grid gap-3 md:grid-cols-2 2xl:grid-cols-3">
                <article v-for="r in reviews.data" :key="r.id" class="card flex flex-col gap-2.5">
                    <header class="flex items-start gap-3">
                        <Avatar :name="r.customer.name" :size="36" />
                        <div class="min-w-0 flex-1">
                            <Link
                                v-if="can('customers')"
                                :href="route('customers.show', r.customer.id)"
                                class="font-semibold hover:underline"
                                >{{ r.customer.name }}</Link><b v-else class="font-semibold">{{ r.customer.name }}</b>
                            <p class="hint truncate">{{ r.trip?.title }}, {{ ago(r.submitted_at) }}</p>
                        </div>
                        <span v-if="r.is_private" class="badge tone-red"><Icon name="lock" :size="12" />Only you</span>
                    </header>
                    <Stars :value="r.rating" :size="17" />
                    <p class="flex-1 text-[13px] text-ink2">{{ r.body || 'They gave stars and wrote nothing.' }}</p>
                    <div v-if="r.reply" class="panel !p-3 text-[12.5px]">
                        <b class="eyebrow">{{
                            r.reply_status === 'approved'
                                ? `${r.answered_by ?? 'You'} replied ${ago(r.replied_at)}`
                                : 'AI wrote this, not sent yet'
                        }}</b>
                        <p class="mt-1 line-clamp-4 text-ink2">{{ r.reply }}</p>
                    </div>
                    <footer class="flex flex-wrap items-center gap-1.5">
                        <button v-if="r.reply_status !== 'approved' && maker" type="button" class="btn btn-solid btn-sm" @click="answer(r)">
                            <Icon name="message" :size="14" />{{ checker ? 'Read and send' : 'Write a reply' }}
                        </button>
                        <span v-if="r.referral" class="badge" :class="r.referral === 'asked' ? 'tone-gray' : 'tone-purple'"
                            ><Icon name="users" :size="12" />{{ referrals[r.referral] }}</span
                        >
                        <button v-else-if="maker && r.rating >= 4" type="button" class="btn btn-ghost btn-sm" @click="refer(r)">
                            <Icon name="gift" :size="14" />Ask for a friend
                        </button>
                    </footer>
                </article>
            </div>
            <div class="mt-3"><Pager :page="reviews" word="reviews" /></div>
        </div>
        <aside class="flex flex-col gap-3">
            <section class="card">
                <h2 class="h3 mb-2">Stars given</h2>
                <HBars :items="spread" color="var(--s4)" />
            </section>
            <section class="card">
                <h2 class="h3">Bring them back</h2>
                <p class="hint mb-1">Write to a group, or save it as a list for your ads.</p>
                <ul class="rows">
                    <li v-for="g in groups" :key="g.key" class="!items-start">
                        <span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-xl bg-g50 text-brand"
                            ><Icon :name="g.icon" :size="16"
                        /></span>
                        <div class="min-w-0 flex-1">
                            <b class="text-[13px] font-medium"
                                >{{ g.name }}<span class="num ml-1.5 text-mut">{{ g.count }}</span></b
                            >
                            <p class="hint">{{ g.why }}</p>
                        </div>
                        <Menu width="230px" :label="`Use the group ${g.name}`">
                            <Link
                                v-if="g.segment && can('aftersales', MAKE)"
                                class="item"
                                :href="route('aftersales.create', { type: 'once', segment: g.segment })"
                                ><Icon name="send" />Write to them</Link
                            >
                            <Link
                                v-if="g.key === 'quoted' && can('leads')"
                                class="item"
                                :href="route('leads.index', { status: 'itinerary_sent' })"
                                ><Icon name="user-plus" />Open these leads</Link
                            >
                            <Link v-if="g.key === 'next_30' && can('documents')" class="item" :href="route('documents.index')"
                                ><Icon name="file-text" />Check their papers</Link
                            >
                            <template v-if="checker && g.count"
                                ><hr />
                                <a class="item" :href="route('feedback.audience', { group: g.key, for: 'meta' })"
                                    ><Icon name="brand-meta" />List for Meta ads</a
                                ><a class="item" :href="route('feedback.audience', { group: g.key, for: 'google' })"
                                    ><Icon name="brand-google" />List for Google ads</a
                                ></template
                            >
                        </Menu>
                    </li>
                </ul>
                <p class="hint mt-3 flex gap-1.5">
                    <Icon name="shield-check" :size="14" class="mt-0.5 shrink-0" />Phones, emails and names in these lists are scrambled
                    first. People who want no offers are left out.
                </p>
            </section>
        </aside>
    </div>

    <Modal
        v-model:open="asking"
        title="Ask for reviews"
        sub="Back home in the last 30 days and not asked yet. It goes out on the channel they already use."
        width="520px"
    >
        <ul class="rows">
            <li v-for="t in waiting" :key="t.id">
                <label class="flex w-full items-center gap-3"
                    ><input v-model="picked" type="checkbox" class="check" :value="t.id" :disabled="!t.reachable" /><span
                        class="min-w-0 flex-1"
                        ><b class="font-medium">{{ t.customer.name }}</b
                        ><span class="hint block truncate">{{ t.title }}</span></span
                    ><span class="hint whitespace-nowrap">{{ t.reachable ? `back ${date(t.ends_on)}` : 'no phone or email' }}</span></label
                >
            </li>
        </ul>
        <template #foot
            ><p class="hint mr-auto">Nobody is asked twice.</p>
            <button type="button" class="btn btn-ghost" @click="asking = false">Cancel</button
            ><button type="button" class="btn btn-cta" :disabled="!picked.length" @click="send">
                <Icon name="send" />Ask {{ plural(picked.length, 'traveller') }}
            </button></template
        >
    </Modal>

    <Modal
        v-model:open="reply.open"
        :title="reply.review ? `Reply to ${reply.review.customer.name}` : ''"
        :sub="reply.review?.trip?.title"
        width="540px"
    >
        <template v-if="reply.review">
            <blockquote class="panel mb-4 text-[13px]">
                <Stars :value="reply.review.rating" />
                <p class="mt-1.5 text-ink2">{{ reply.review.body || 'They gave stars and wrote nothing.' }}</p>
            </blockquote>
            <label class="label" for="review-reply">Your reply</label>
            <textarea
                id="review-reply"
                v-model="reply.text"
                class="input"
                rows="6"
                maxlength="2000"
                :placeholder="reply.busy ? 'Writing…' : ''"
                :disabled="reply.busy"
            />
            <p class="hint mt-2">
                {{
                    checker
                        ? 'It goes to the traveller on the channel they use. Nothing is sent until you press Send.'
                        : 'Someone with checker rights reads it and sends it.'
                }}
            </p>
        </template>
        <template #foot
            ><button type="button" class="btn btn-ghost mr-auto" :disabled="reply.busy" @click="write">
                <Icon name="sparkles" />Write another one</button
            ><button type="button" class="btn btn-ghost" @click="reply.open = false">Close</button
            ><button v-if="checker" type="button" class="btn btn-cta" :disabled="reply.busy || !reply.text" @click="post">
                <Icon name="send" />Send
            </button></template
        >
    </Modal>
</template>
