<script setup>
import { Link, router } from '@inertiajs/vue3';
import CopyButton from '@/components/ui/CopyButton.vue';
import Empty from '@/components/ui/Empty.vue';
import Stars from '@/components/ui/Stars.vue';
import { can, MAKE } from '@/lib/access';
import { ago, date } from '@/lib/format';

const props = defineProps({ lead: { type: Object, required: true }, data: { type: Object, required: true } });
const request = () => router.post(route('feedback.request'), { trip_ids: [props.lead.trip.id] }, { preserveScroll: true });
const referral = () => router.post(route('feedback.referral', props.lead.customer.id), {}, { preserveScroll: true });
</script>

<template>
    <div class="grid items-start gap-4 lg:grid-cols-2">
        <section class="card">
            <header class="mb-2 flex items-center justify-between">
                <h2 class="h3">Review</h2>
                <button
                    v-if="data.can_ask && can('feedback', MAKE) && !data.reviews.some((r) => r.submitted_at)"
                    type="button"
                    class="btn btn-soft btn-sm"
                    @click="request"
                >
                    <Icon name="star" :size="14" />Ask for a review
                </button>
            </header>
            <Empty
                v-if="!data.reviews.length"
                small
                icon="star"
                title="No review yet"
                text="It is asked for two days after they come home."
            />
            <article v-for="r in data.reviews" :key="r.id" class="border-t border-line py-3 first:border-0">
                <template v-if="r.submitted_at"
                    ><p class="flex items-center gap-2">
                        <Stars :value="r.rating" /><span class="hint">{{ date(r.submitted_at) }}</span
                        ><span v-if="r.is_private" class="badge tone-amber">Only for the owner</span>
                    </p>
                    <p class="mt-1.5 text-[13.5px]">{{ r.body }}</p>
                    <p v-if="r.reply" class="panel mt-2 text-[13px]">
                        <b>{{ r.reply_status === 'approved' ? 'Our reply' : 'Reply waiting for approval' }}</b><br />{{ r.reply }}
                    </p></template
                >
                <p v-else class="flex items-center justify-between text-[13px]">
                    Asked {{ ago(r.requested_at) }}, no answer yet<CopyButton :text="r.page" class="btn btn-ghost btn-sm">Link</CopyButton>
                </p>
            </article>
        </section>
        <section class="card">
            <header class="mb-2 flex items-center justify-between">
                <h2 class="h3">Friends they sent us</h2>
                <button
                    v-if="data.can_ask && lead.customer && can('feedback', MAKE)"
                    type="button"
                    class="btn btn-soft btn-sm"
                    @click="referral"
                >
                    <Icon name="gift" :size="14" />Ask for a referral
                </button>
            </header>
            <Empty v-if="!data.referrals.length" small icon="gift" title="No referral yet" />
            <ul v-else class="rows">
                <li v-for="r in data.referrals" :key="r.id">
                    <span class="font-medium">{{ r.name }}</span><Link v-if="r.lead" :href="route('leads.show', r.lead.id)" class="link">{{
                        r.lead.ref
                    }}</Link
                    ><span v-else class="badge tone-gray">{{ { asked: 'Asked', received: 'Received', booked: 'Booked' }[r.status] }}</span>
                </li>
            </ul>
        </section>
    </div>
</template>
