<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import AskSupplier from '@/components/bookings/AskSupplier.vue';
import ItemForm from '@/components/bookings/ItemForm.vue';
import Tickets from '@/components/bookings/Tickets.vue';
import SendPapers from '@/components/trips/SendPapers.vue';
import TripFolder from '@/components/trips/TripFolder.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import FileButton from '@/components/ui/FileButton.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { allows, can, CHECK, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { ago, date, money, people, plural } from '@/lib/format';
import { fileCategory, itemLine, itemPlace } from '@/lib/items';
import { itemKinds } from '@/lib/words';

const props = defineProps({
    trip: Object,
    customer: Object,
    items: Array,
    files: Array,
    account: Object,
    profit: Object,
    catalogue: Array,
    team: Array,
    deliveries: Array,
    sending: Object,
    folder: Object,
});
const active = computed(() => props.items.filter((item) => item.status !== 'cancelled'));
const booked = computed(() => active.value.filter((item) => item.status === 'confirmed').length);
const open = computed(() => active.value.filter((item) => item.status !== 'confirmed'));
const maker = can('bookings', MAKE);
const box = reactive({ item: false, ask: false, tickets: false, send: false, folder: false, wants: false, cancel: false });
const picked = ref(null);
const only = ref(null);
const agency = usePage().props.agency.name;
const show = (name, item = null) => ((picked.value = item), (box[name] = true));
const tickets = (id = null) => ((only.value = id), (box.tickets = true));
const upload = (files, item) =>
    router.post(
        route('bookings.files.store', props.trip.id),
        { files, category: fileCategory[item.kind] ?? 'other', item_id: item.id },
        { preserveScroll: true, forceFormData: true },
    );
const book = (item) =>
    router.patch(route('bookings.items.update', [props.trip.id, item.id]), { ...item, status: 'confirmed' }, { preserveScroll: true });
async function remove(item) {
    if (await ask(`Remove ${item.name}?`, { text: 'Its files stay with the trip.', action: 'Remove', danger: true }))
        router.delete(route('bookings.items.destroy', [props.trip.id, item.id]), { preserveScroll: true });
}
const labels = { hotel: 'Hotel', meal: 'Meals', room: 'Rooms', flight: 'Flight', guide: 'Guide', vehicle: 'Vehicle', budget: 'Budget' };
const wants = useForm({ wants: {}, requests: '', starts_on: '', ends_on: '', adults: 1, children: 0 });
const editWants = () => (
    Object.assign(wants, {
        wants: { ...props.trip.wants },
        requests: props.trip.requests ?? '',
        starts_on: props.trip.starts_on,
        ends_on: props.trip.ends_on,
        adults: props.trip.adults,
        children: props.trip.children,
    }),
    (box.wants = true)
);
const saveWants = () =>
    wants.patch(route('bookings.update', props.trip.id), { preserveScroll: true, onSuccess: () => (box.wants = false) });
const setOwner = (id) => router.patch(route('bookings.update', props.trip.id), { owner_id: id }, { preserveScroll: true });
const cancelling = useForm({ reason: '' });
const cancel = () => cancelling.post(route('bookings.cancel', props.trip.id), { onSuccess: () => (box.cancel = false) });
const advance = computed(() => props.account?.invoices.find((i) => ['advance', 'full'].includes(i.kind) && i.status !== 'cancelled'));
</script>

<template>
    <PageHead :title="customer.name" :back="{ href: route('bookings.index'), label: 'All bookings' }">
        <template #sub
            >{{ trip.title }}, {{ trip.nights + 1 }} days, {{ date(trip.starts_on) }} to {{ date(trip.ends_on) }},
            {{ people(trip.adults, trip.children) }}
            <span class="ml-1.5 inline-flex gap-1.5 align-middle"
                ><StatusBadge set="tripStatus" :value="trip.status" /><span class="badge" :class="open.length ? 'tone-amber' : 'tone-green'"
                    >{{ booked }} of {{ active.length }} booked</span
                ></span
            ></template
        >
        <button type="button" class="btn btn-ghost" @click="box.folder = true"><Icon name="folder" />Trip file</button>
        <button type="button" class="btn btn-ghost" @click="tickets()">
            <Icon name="ticket" />Tickets<span class="badge tone-green">{{ files.length }}</span>
        </button>
        <Menu width="220px"
            ><Link v-if="can('leads') && trip.lead_id" :href="route('leads.show', trip.lead_id)" class="item"
                ><Icon name="user" />Open the lead</Link
            ><Link v-if="can('documents')" :href="route('documents.show', trip.id)" class="item"
                ><Icon name="file-text" />Open documents</Link
            ><a :href="trip.portal" target="_blank" rel="noopener" class="item"><Icon name="external-link" />See the traveller page</a
            ><template v-if="can('bookings', CHECK) && !['cancelled', 'completed'].includes(trip.status)"
                ><hr />
                <button type="button" class="item danger" @click="box.cancel = true">
                    <Icon name="circle-x" />Cancel the trip
                </button></template
            ></Menu
        >
        <button v-if="maker" type="button" class="btn btn-cta" @click="box.send = true"><Icon name="send" />Send booking details</button>
    </PageHead>

    <p v-if="trip.cancel_reason" class="mb-4 rounded-2xl bg-red-bg px-4 py-3 text-[13px] text-red">
        <b>Cancelled on {{ date(trip.cancelled_at) }}.</b> {{ trip.cancel_reason }}
    </p>
    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_340px]">
        <div class="flex min-w-0 flex-col gap-4">
            <section class="card card-flush">
                <header class="flex items-center justify-between px-5 pt-4 pb-3">
                    <h2 class="h3">What has to be booked</h2>
                    <button v-if="maker" type="button" class="btn btn-ghost btn-sm" @click="show('item')">
                        <Icon name="plus" :size="15" />Add an item
                    </button>
                </header>
                <Empty
                    v-if="!items.length"
                    icon="briefcase"
                    title="Nothing listed yet"
                    text="Add the hotels, the car, the guide and the permits."
                    ><button v-if="maker" type="button" class="btn btn-cta btn-sm" @click="show('item')">Add an item</button></Empty
                >
                <ul v-else>
                    <li
                        v-for="item in items"
                        :key="item.id"
                        class="flex flex-wrap gap-x-4 gap-y-3 border-t border-line px-5 py-4"
                        :class="item.status === 'cancelled' && 'opacity-55'"
                    >
                        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-soft text-ink3"
                            ><Icon :name="itemKinds[item.kind].icon" :size="18"
                        /></span>
                        <div class="min-w-0 flex-1 basis-52 text-[13px]">
                            <p class="text-[14px] font-semibold">{{ item.name }}</p>
                            <p v-if="itemPlace(item)" class="text-ink2">{{ itemPlace(item) }}</p>
                            <p class="text-ink2">{{ itemLine(item, catalogue) }}</p>
                            <p class="hint">
                                {{
                                    item.vendor
                                        ? `${item.vendor}${item.reference ? `, reference ${item.reference}` : ''}`
                                        : 'No supplier yet'
                                }}{{ item.status === 'requested' ? `, asked ${ago(item.requested_at)}` : '' }}
                            </p>
                            <p v-if="item.note" class="mt-1 text-amber">{{ item.note }}</p>
                        </div>
                        <div class="flex w-full flex-col items-start gap-2 sm:w-auto sm:items-end">
                            <span class="flex items-center gap-2"
                                ><b v-if="item.cost" class="num text-[13px]">{{ money(item.cost, trip.currency) }}</b
                                ><StatusBadge set="itemStatus" :value="item.status"
                            /></span>
                            <span v-if="maker" class="flex flex-wrap items-center gap-1.5">
                                <button
                                    v-if="item.status === 'pending' && allows('suppliers')"
                                    type="button"
                                    class="btn btn-soft btn-sm"
                                    @click="show('ask', item)"
                                >
                                    <Icon name="mail" :size="14" />Ask supplier
                                </button>
                                <button
                                    v-if="['pending', 'requested'].includes(item.status)"
                                    type="button"
                                    class="btn btn-ghost btn-sm"
                                    @click="item.reference ? book(item) : show('item', { ...item, status: 'confirmed' })"
                                >
                                    <Icon name="check" :size="14" />Mark booked
                                </button>
                                <FileButton multiple :max-mb="15" class="btn btn-ghost btn-sm" @pick="(files) => upload(files, item)"
                                    ><Icon name="upload" :size="14" />Upload</FileButton
                                >
                                <button
                                    v-if="item.files.length"
                                    type="button"
                                    class="btn btn-soft btn-sm"
                                    :aria-label="`${plural(item.files.length, 'file')} for ${item.name}`"
                                    @click="tickets(item.id)"
                                >
                                    <Icon name="ticket" :size="14" />{{ item.files.length }}
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-ghost btn-icon btn-sm"
                                    :aria-label="`Edit ${item.name}`"
                                    @click="show('item', item)"
                                >
                                    <Icon name="pencil" :size="14" />
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-ghost btn-icon btn-sm"
                                    :aria-label="`Remove ${item.name}`"
                                    @click="remove(item)"
                                >
                                    <Icon name="trash" :size="14" />
                                </button>
                            </span>
                        </div>
                    </li>
                </ul>
                <footer v-if="profit?.has_cost" class="flex flex-wrap gap-x-6 gap-y-1 border-t border-line bg-soft px-5 py-3 text-[13px]">
                    <span
                        >You charge <b class="num">{{ money(profit.sell, trip.currency) }}</b></span
                    ><span
                        >It costs you <b class="num">{{ money(profit.cost, trip.currency) }}</b></span
                    ><span
                        >You keep
                        <b class="num" :class="profit.keep < 0 ? 'text-red' : 'text-brand'"
                            >{{ money(profit.keep, trip.currency) }}, {{ profit.margin }}%</b
                        ></span
                    >
                </footer>
            </section>
            <section v-if="deliveries.length" class="card">
                <h2 class="h3 mb-1">What was sent</h2>
                <ul class="rows text-[13px]">
                    <li v-for="d in deliveries" :key="d.id">
                        <span class="min-w-0"
                            ><b class="block font-medium"
                                >{{
                                    { pack: 'Travel pack', papers: 'Papers', booking: 'Booking details', ask: 'Asked for papers' }[d.kind]
                                }}
                                to {{ d.recipient }}</b
                            ><span class="hint block truncate">{{ d.items.length ? d.items.join(', ') : 'No attachment' }}</span></span
                        ><span class="hint shrink-0 text-right">{{ ago(d.at) }}<br />{{ d.by ?? 'Automatic' }}</span>
                    </li>
                </ul>
            </section>
        </div>

        <aside class="flex flex-col gap-4">
            <section class="card">
                <h2 class="h3">What the traveller wants</h2>
                <p class="hint mb-2">Their wishes, not what was booked.</p>
                <ul class="rows text-[13px]">
                    <li>
                        <span class="text-ink3">Phone</span><b class="font-medium">{{ customer.phone ?? 'Not known' }}</b>
                    </li>
                    <li>
                        <span class="text-ink3">Came from</span><b class="text-right font-medium">{{ customer.source ?? 'Not known' }}</b>
                    </li>
                    <template v-for="(label, key) in labels" :key="key"
                        ><li v-if="trip.wants[key]">
                            <span class="text-ink3">{{ label }}</span><b class="text-right font-medium">{{ trip.wants[key] }}</b>
                        </li></template
                    >
                </ul>
                <p v-if="trip.requests" class="panel mt-3 text-[13px]">
                    <span class="hint block">Special requests</span>{{ trip.requests }}
                </p>
                <label class="mt-3 block"
                    ><span class="label">Who looks after it</span
                    ><select class="input input-sm" :value="trip.owner?.id" :disabled="!maker" @change="setOwner($event.target.value)">
                        <option v-for="u in team" :key="u.id" :value="u.id">{{ u.name }}</option>
                    </select></label
                >
                <button v-if="maker" type="button" class="btn btn-ghost btn-sm mt-3 w-full" @click="editWants">
                    <Icon name="pencil" :size="14" />Edit the trip
                </button>
            </section>
            <section v-if="account" class="card">
                <h2 class="h3 mb-1">Payment</h2>
                <ul class="rows text-[13px]">
                    <li v-if="advance">
                        <span class="text-ink3">{{ advance.title }}</span><span class="flex items-center gap-2"
                            ><b class="num font-semibold">{{ money(advance.amount, trip.currency) }}</b
                            ><StatusBadge set="invoiceStatus" :value="advance.status"
                        /></span>
                    </li>
                    <li>
                        <span class="text-ink3">Paid so far</span><b class="num font-semibold">{{ money(account.paid, trip.currency) }}</b>
                    </li>
                    <li>
                        <span class="text-ink3">Still to come</span
                        ><b class="num font-semibold" :class="account.overdue && 'text-red'">{{ money(account.balance, trip.currency) }}</b>
                    </li>
                    <li v-if="account.next_due">
                        <span class="text-ink3">Next due</span><b class="font-medium">{{ date(account.next_due.due_on) }}</b>
                    </li>
                </ul>
                <Link :href="route('payments.show', trip.id)" class="btn btn-ghost btn-sm mt-3 w-full"
                    >All payments<Icon name="arrow-right" :size="14"
                /></Link>
            </section>
            <section v-if="trip.emergency_contacts.length" class="card">
                <h2 class="h3 mb-1">Emergency contacts</h2>
                <ul class="rows text-[13px]">
                    <li v-for="c in trip.emergency_contacts" :key="c.phone">
                        <span class="text-ink3">{{ c.name }}</span><b class="font-medium">{{ c.phone }}</b>
                    </li>
                </ul>
            </section>
        </aside>
    </div>

    <ItemForm v-model:open="box.item" :trip="trip" :item="picked" :catalogue="catalogue" />
    <AskSupplier v-model:open="box.ask" :trip="trip" :item="picked" :agency="agency" />
    <Tickets v-model:open="box.tickets" :trip="trip" :items="items" :files="files" :only="only" />
    <SendPapers
        v-model:open="box.send"
        :trip="trip"
        :data="sending"
        :team="team"
        url="bookings.send"
        :note="
            open.length
                ? `${plural(open.length, 'item is', 'items are')} not booked yet: ${open.map((i) => i.name).join(', ')}. The message says so.`
                : ''
        "
    />
    <TripFolder v-model:open="box.folder" :trip="trip" :folder="folder" />
    <Modal v-model:open="box.wants" title="Edit the trip" width="600px"
        ><form id="wants-form" class="flex flex-col gap-4" @submit.prevent="saveWants">
            <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <Field v-slot="{ id }" label="Starts" :error="wants.errors.starts_on"
                    ><input :id="id" v-model="wants.starts_on" type="date" class="input" required /></Field
                ><Field v-slot="{ id }" label="Ends" :error="wants.errors.ends_on"
                    ><input :id="id" v-model="wants.ends_on" type="date" class="input" :min="wants.starts_on" required /></Field
                ><Field v-slot="{ id }" label="Adults"
                    ><input :id="id" v-model="wants.adults" type="number" min="1" class="input" required /></Field
                ><Field v-slot="{ id }" label="Children"
                    ><input :id="id" v-model="wants.children" type="number" min="0" class="input"
                /></Field>
            </div>
            <div class="grid gap-3 sm:grid-cols-2">
                <Field v-for="(label, key) in labels" :key="key" v-slot="{ id }" :label="label"
                    ><input :id="id" v-model="wants.wants[key]" class="input" maxlength="120"
                /></Field>
            </div>
            <Field v-slot="{ id }" label="Special requests">
                <textarea :id="id" v-model="wants.requests" class="input" rows="3" maxlength="2000" />
            </Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="box.wants = false">Cancel</button
            ><button form="wants-form" class="btn btn-cta" :disabled="wants.processing">Save</button></template
        ></Modal
    >
    <Modal v-model:open="box.cancel" title="Cancel this trip?" :sub="`${customer.name}, ${trip.title}`" width="460px"
        ><form id="cancel-form" class="flex flex-col gap-3" @submit.prevent="cancel">
            <p class="text-[13px] text-ink2">
                Unpaid invoices are closed, open supplier requests are marked as cancelled and the lead is marked as lost. Money that was
                paid is not sent back by itself.
            </p>
            <Field v-slot="{ id }" label="Reason" :error="cancelling.errors.reason">
                <textarea :id="id" v-model="cancelling.reason" class="input" rows="3" maxlength="300" required />
            </Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="box.cancel = false">Keep the trip</button
            ><button form="cancel-form" class="btn btn-danger" :disabled="cancelling.processing">Cancel the trip</button></template
        ></Modal
    >
</template>
