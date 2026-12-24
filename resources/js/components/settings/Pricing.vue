<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import { ask } from '@/lib/confirm';
import { priceCategories, priceUnits } from '@/lib/connections';
import { date, money, nights, plural, today } from '@/lib/format';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean, makes: Boolean });
const search = ref('');
const category = ref('all');
const waiting = computed(() => props.desk.items.filter((item) => item.status === 'draft').length);
const groups = computed(() => ({
    all: 'All',
    ...(waiting.value ? { waiting: `Waiting for approval (${waiting.value})` } : {}),
    ...Object.fromEntries(Object.entries(priceCategories).filter(([key]) => props.desk.items.some((item) => item.category === key))),
}));
const shown = computed(() => {
    const words = search.value.toLowerCase();

    return props.desk.items.filter(
        (item) =>
            (category.value === 'all' || (category.value === 'waiting' ? item.status === 'draft' : item.category === category.value)) &&
            (!words || [item.name, item.destination, item.season, item.hotel_category].join(' ').toLowerCase().includes(words)),
    );
});

const open = ref(false);
const editing = ref(null);
const empty = {
    name: '',
    category: 'package',
    destination: '',
    nights: null,
    hotel_category: '',
    season: '',
    valid_from: '',
    valid_to: '',
    unit: 'person',
    price: null,
    supplier_cost: null,
    notes: '',
};
const form = useForm({ ...empty });
function edit(item) {
    editing.value = item;
    form.defaults(item ? Object.fromEntries(Object.keys(empty).map((key) => [key, item[key] ?? empty[key]])) : { ...empty });
    form.reset();
    form.clearErrors();
    open.value = true;
}
function save() {
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.patch(route('settings.prices.update', editing.value.id), options);
    else form.post(route('settings.prices.store'), options);
}
const approve = (item) => router.post(route('settings.prices.approve', item.id), {}, { preserveScroll: true, preserveState: true });
async function remove(item) {
    if (
        await ask(`Remove ${item.name}?`, {
            text: 'AI stops quoting it. Trips already quoted keep their price.',
            action: 'Remove',
            danger: true,
        })
    )
        router.delete(route('settings.prices.destroy', item.id), { preserveScroll: true, preserveState: true });
}
const valid = (item) => [item.season, item.valid_to ? `until ${date(item.valid_to)}` : null].filter(Boolean).join(', ') || 'Always';
const isOver = (item) => item.valid_to && item.valid_to < today();
</script>

<template>
    <section class="card card-flush">
        <div class="flex flex-wrap items-start justify-between gap-3 p-4 sm:p-5">
            <p class="sub max-w-2xl">
                AI takes prices from this list and nowhere else. If a trip is not here, it says "price on request" and asks you. Only
                approved prices are quoted.
            </p>
            <button v-if="makes" type="button" class="btn btn-cta btn-sm" @click="edit(null)">
                <Icon name="plus" :size="15" />Add a price
            </button>
        </div>
        <div class="flex flex-wrap items-center gap-2 border-t border-line px-4 py-3 sm:px-5">
            <SearchBox class="w-full sm:w-64" placeholder="Search prices" :wait="120" @search="(value) => (search = value)" />
            <div class="scroll-thin flex max-w-full gap-1.5 overflow-x-auto">
                <button
                    v-for="(label, key) in groups"
                    :key="key"
                    type="button"
                    class="chip shrink-0"
                    :class="{ on: category === key }"
                    :aria-pressed="category === key"
                    @click="category = key"
                >
                    {{ label }}
                </button>
            </div>
        </div>
        <div v-if="shown.length" class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th class="max-sm:hidden">Kind</th>
                        <th class="max-sm:hidden">Season</th>
                        <th class="right max-sm:hidden">You pay</th>
                        <th class="right">Price</th>
                        <th class="max-sm:hidden">Status</th>
                        <th class="stay"><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="item in shown" :key="item.id">
                        <td>
                            <b class="font-semibold">{{ item.name }}</b><span class="hint block">{{
                                [item.destination, item.nights && nights(item.nights), item.hotel_category].filter(Boolean).join(', ')
                            }}</span
                            ><span class="hint block sm:hidden" :class="isOver(item) && '!text-red'">{{
                                item.status === 'approved' ? valid(item) : 'Draft, not quoted yet'
                            }}</span>
                        </td>
                        <td class="max-sm:hidden">{{ priceCategories[item.category] }}</td>
                        <td class="max-sm:hidden" :class="isOver(item) && 'text-red'">{{ valid(item) }}</td>
                        <td class="right num text-ink3 max-sm:hidden">
                            {{ item.supplier_cost === null ? '' : money(item.supplier_cost) }}
                        </td>
                        <td class="right num">
                            <b class="font-semibold">{{ money(item.price) }}</b><span class="hint block">{{ priceUnits[item.unit] }}</span>
                        </td>
                        <td class="max-sm:hidden">
                            <Badge v-if="item.status === 'approved'" :tone="isOver(item) ? 'red' : 'green'">{{
                                isOver(item) ? 'Out of date' : 'Approved'
                            }}</Badge><Badge v-else tone="amber">Draft</Badge>
                        </td>
                        <td class="stay">
                            <div class="flex justify-end gap-1">
                                <button
                                    v-if="item.status !== 'approved' && checks"
                                    type="button"
                                    class="btn btn-soft btn-sm"
                                    @click="approve(item)"
                                >
                                    <Icon name="check" :size="15" /><span class="max-sm:sr-only">Approve</span></button
                                ><button
                                    v-if="makes"
                                    type="button"
                                    class="btn btn-plain btn-icon"
                                    :aria-label="`Change ${item.name}`"
                                    @click="edit(item)"
                                >
                                    <Icon name="pencil" :size="16" /></button
                                ><button
                                    v-if="checks"
                                    type="button"
                                    class="btn btn-plain btn-icon"
                                    :aria-label="`Remove ${item.name}`"
                                    @click="remove(item)"
                                >
                                    <Icon name="trash" :size="16" />
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <Empty
            v-else
            icon="tag"
            :title="desk.items.length ? 'Nothing matches' : 'No prices yet'"
            :text="
                desk.items.length
                    ? 'Try another word or kind.'
                    : 'Add your first package. Until then AI answers every price question with price on request.'
            "
        />
        <p v-if="shown.length" class="hint border-t border-line px-5 py-3">{{ plural(shown.length, 'price') }}</p>
    </section>

    <Modal
        v-model:open="open"
        :title="editing ? `Change ${editing.name}` : 'Add a price'"
        :sub="checks ? 'It is approved as soon as you save it.' : 'It waits as a draft until a checker approves it.'"
        width="620px"
    >
        <form id="price-form" class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field v-slot="{ id }" label="Item" class="sm:col-span-2" :error="form.errors.name"
                ><input :id="id" v-model="form.name" class="input" maxlength="160" placeholder="Bhutan 5N/6D standard"
            /></Field>
            <Field v-slot="{ id }" label="Kind" :error="form.errors.category"
                ><select :id="id" v-model="form.category" class="input">
                    <option v-for="(label, key) in priceCategories" :key="key" :value="key">{{ label }}</option>
                </select></Field
            >
            <Field v-slot="{ id }" label="Destination" optional :error="form.errors.destination"
                ><input :id="id" v-model="form.destination" class="input" maxlength="120"
            /></Field>
            <Field v-slot="{ id }" label="Price" :error="form.errors.price"
                ><input :id="id" v-model="form.price" type="number" min="0" step="any" class="input"
            /></Field>
            <Field v-slot="{ id }" label="The price is" :error="form.errors.unit"
                ><select :id="id" v-model="form.unit" class="input">
                    <option v-for="(label, key) in priceUnits" :key="key" :value="key">{{ label }}</option>
                </select></Field
            >
            <Field
                v-slot="{ id }"
                label="What you pay the supplier"
                optional
                :error="form.errors.supplier_cost"
                hint="Travellers and AI never see this."
                ><input :id="id" v-model="form.supplier_cost" type="number" min="0" step="any" class="input"
            /></Field>
            <Field v-slot="{ id }" label="Nights" optional :error="form.errors.nights"
                ><input :id="id" v-model="form.nights" type="number" min="1" max="60" class="input"
            /></Field>
            <Field v-slot="{ id }" label="Hotel category" optional :error="form.errors.hotel_category"
                ><input :id="id" v-model="form.hotel_category" class="input" maxlength="40" placeholder="3 Star Premium"
            /></Field>
            <Field v-slot="{ id }" label="Season" optional :error="form.errors.season"
                ><input :id="id" v-model="form.season" class="input" maxlength="80" placeholder="All year"
            /></Field>
            <Field v-slot="{ id }" label="Valid from" optional :error="form.errors.valid_from"
                ><input :id="id" v-model="form.valid_from" type="date" class="input"
            /></Field>
            <Field v-slot="{ id }" label="Valid until" optional :error="form.errors.valid_to"
                ><input :id="id" v-model="form.valid_to" type="date" class="input" :min="form.valid_from"
            /></Field>
            <Field v-slot="{ id }" label="Note for the team" optional class="sm:col-span-2" :error="form.errors.notes">
                <textarea :id="id" v-model="form.notes" class="input" rows="2" maxlength="500" />
            </Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="price-form" class="btn btn-solid" :disabled="form.processing">Save</button></template
        >
    </Modal>
</template>
