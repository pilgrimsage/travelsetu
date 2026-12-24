<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import ChannelBadge from '@/components/ui/ChannelBadge.vue';
import Empty from '@/components/ui/Empty.vue';
import Modal from '@/components/ui/Modal.vue';
import { allows, can, MAKE } from '@/lib/access';
import { dateTime } from '@/lib/format';

/** Everything else in the pack: tickets, money papers, our own papers, and what went out. */
const props = defineProps({
    trip: { type: Object, required: true },
    papers: { type: Object, required: true },
    deliveries: { type: Array, required: true },
});
const open = defineModel('open', { type: Boolean, default: false });
const tab = ref('trip');
const tabs = { trip: 'Trip', money: 'Money', own: 'Ours', sent: 'Sent' };
const about = { trip: 'Uploaded on each booking.', money: 'Made in Payments.', own: 'What your agency adds.' };
const maker = can('documents', MAKE) && allows('documents');
const contacts = useForm({ emergency_contacts: [] });
watch(open, (isOpen) => isOpen && (contacts.emergency_contacts = props.trip.emergency_contacts.map((c) => ({ ...c }))));
const mark = (key, done) =>
    router.patch(route('documents.update', props.trip.id), { own: { key, done } }, { preserveScroll: true, preserveState: true });
const saveContacts = () => contacts.patch(route('documents.update', props.trip.id), { preserveScroll: true, preserveState: true });
</script>

<template>
    <Modal v-model:open="open" side title="Paperwork" :sub="trip.title" width="520px">
        <nav class="mb-4 flex gap-1.5">
            <button v-for="(label, key) in tabs" :key="key" type="button" class="chip" :class="{ on: tab === key }" @click="tab = key">
                {{ label }}
            </button>
        </nav>
        <template v-if="tab !== 'sent'">
            <p class="hint mb-1">{{ about[tab] }}</p>
            <Empty v-if="!papers[tab].length" small icon="file" title="Nothing here yet" />
            <ul v-else class="rows text-[13px]">
                <li v-for="paper in papers[tab]" :key="paper.key">
                    <span class="flex min-w-0 items-center gap-3"
                        ><Icon
                            :name="paper.ok ? 'circle-check' : 'circle-dashed'"
                            :size="18"
                            :class="paper.ok ? 'text-g500' : 'text-mut'"
                        /><span class="min-w-0"
                            ><b class="block font-medium">{{ paper.label }}</b
                            ><span class="hint">{{ paper.why }}</span></span
                        ></span
                    ><button
                        v-if="tab === 'own' && maker && (!paper.ok || paper.by_hand)"
                        type="button"
                        class="btn btn-ghost btn-sm"
                        @click="mark(paper.key, !paper.by_hand)"
                    >
                        {{ paper.by_hand ? 'Undo' : 'Mark done' }}
                    </button>
                </li>
            </ul>
            <form v-if="tab === 'own'" class="panel mt-4" @submit.prevent="saveContacts">
                <h3 class="h3 mb-2">Emergency contacts</h3>
                <div v-for="(c, i) in contacts.emergency_contacts" :key="i" class="mb-2 flex gap-2">
                    <input
                        v-model="c.name"
                        class="input input-sm"
                        placeholder="24 hour line"
                        :aria-label="`Contact ${i + 1}`"
                        required
                    /><input v-model="c.phone" class="input input-sm" placeholder="Phone" :aria-label="`Phone ${i + 1}`" required /><button
                        type="button"
                        class="btn btn-ghost btn-icon btn-sm"
                        :aria-label="`Remove contact ${i + 1}`"
                        @click="contacts.emergency_contacts.splice(i, 1)"
                    >
                        <Icon name="x" :size="14" />
                    </button>
                </div>
                <p v-if="contacts.hasErrors" class="error mb-2">{{ Object.values(contacts.errors)[0] }}</p>
                <div v-if="maker" class="flex gap-2">
                    <button type="button" class="btn btn-ghost btn-sm" @click="contacts.emergency_contacts.push({ name: '', phone: '' })">
                        <Icon name="plus" :size="14" />Add a contact</button
                    ><button class="btn btn-solid btn-sm ml-auto" :disabled="contacts.processing">Save</button>
                </div>
            </form>
            <Link v-if="tab === 'trip' && can('bookings')" :href="route('bookings.show', trip.id)" class="btn btn-ghost btn-sm mt-4 w-full"
                >Open the booking</Link
            >
            <Link v-if="tab === 'money' && can('payments')" :href="route('payments.show', trip.id)" class="btn btn-ghost btn-sm mt-4 w-full"
                >Open payments</Link
            >
        </template>
        <template v-else
            ><Empty v-if="!deliveries.length" small icon="send" title="Nothing was sent yet" />
            <ul v-else class="flex flex-col gap-3 text-[13px]">
                <li v-for="d in deliveries" :key="d.id" class="rounded-2xl border border-line p-3.5">
                    <p class="flex items-center gap-2">
                        <b>{{
                            { pack: 'Travel pack', papers: 'Papers', booking: 'Booking details', ask: 'Asked for papers' }[d.kind]
                        }}</b><ChannelBadge :channel="d.channel" class="ml-auto" />
                    </p>
                    <p class="hint">To {{ d.recipient }}, {{ dateTime(d.at) }}, by {{ d.by ?? 'the automatic rule' }}</p>
                    <p v-if="d.items.length" class="mt-1.5 text-ink2">{{ d.items.join(', ') }}</p>
                    <details class="mt-1.5">
                        <summary class="link cursor-pointer text-[12px]">Read the message</summary>
                        <p class="mt-1.5 whitespace-pre-line text-ink2">{{ d.message }}</p>
                    </details>
                </li>
            </ul></template
        >
    </Modal>
</template>
