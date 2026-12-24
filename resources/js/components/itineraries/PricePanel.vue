<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Field from '@/components/ui/Field.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { can } from '@/lib/access';
import { date, money } from '@/lib/format';
import { priceOf } from '@/lib/itinerary';

const props = defineProps({ prices: { type: Array, default: () => [] }, nights: { type: Number, default: 0 } });
const draft = defineModel({ type: Object, required: true });
const reasons = ['Repeat customer', 'Group booking', 'Off season', 'Agent (B2B) rate', 'Matching another quote'];
const sum = computed(() => priceOf(draft.value));
const people = computed(() => Number(draft.value.adults) + Number(draft.value.children));
const loss = computed(() =>
    draft.value.supplier_cost && sum.value.perPerson ? Math.max(0, draft.value.supplier_cost - sum.value.perPerson) * people.value : 0,
);
const profit = computed(() =>
    draft.value.supplier_cost && sum.value.perPerson ? (sum.value.perPerson - draft.value.supplier_cost) * people.value : null,
);
function use(id) {
    const item = props.prices.find((p) => p.id === Number(id));
    draft.value.price_item_id = item?.id ?? null;
    if (item) Object.assign(draft.value, { base_price: item.price, supplier_cost: item.supplier_cost, currency: item.currency });
}
</script>

<template>
    <div class="grid gap-3 md:grid-cols-4">
        <Field
            v-slot="{ id }"
            class="md:col-span-2"
            label="From your approved prices"
            :hint="prices.length ? '' : 'No approved price for this place yet.'"
            ><select :id="id" class="input input-sm" :value="draft.price_item_id ?? ''" @change="use($event.target.value)">
                <option value="">Typed by hand</option>
                <option v-for="p in prices" :key="p.id" :value="p.id">
                    {{ p.name }}, {{ p.nights }}N, {{ p.hotel_category }}, {{ money(p.price, p.currency)
                    }}{{ p.valid_to ? `, until ${date(p.valid_to)}` : '' }}
                </option>
            </select></Field
        >
        <Field v-slot="{ id }" label="Price per person"
            ><input
                :id="id"
                v-model.number="draft.base_price"
                type="number"
                min="0"
                step="any"
                class="input input-sm"
                @input="draft.price_item_id = null"
        /></Field>
        <Field v-slot="{ id }" label="What it costs you" hint="Per person. Never shown to them."
            ><input :id="id" v-model.number="draft.supplier_cost" type="number" min="0" step="any" class="input input-sm"
        /></Field>
        <Field label="Discount"
            ><div class="flex gap-1.5">
                <input
                    v-model.number="draft.discount_value"
                    type="number"
                    min="0"
                    step="any"
                    class="input input-sm"
                    aria-label="Discount"
                /><select v-model="draft.discount_type" class="input input-sm !w-24 shrink-0" aria-label="Kind of discount">
                    <option value="amount">off each</option>
                    <option value="percent">%</option>
                </select>
            </div></Field
        >
        <Field v-slot="{ id }" class="md:col-span-2" label="Reason" optional
            ><input :id="id" v-model="draft.discount_reason" class="input input-sm" list="discount-reasons" maxlength="120" /><datalist
                id="discount-reasons"
            >
                <option v-for="r in reasons" :key="r" :value="r" /></datalist
        ></Field>
        <Toggle v-model="draft.show_original_price" class="self-end pb-1.5" label="Show the old price" />
    </div>
    <div class="mt-3 flex flex-wrap items-center gap-x-6 gap-y-1 rounded-xl bg-soft px-4 py-3 text-[13px]">
        <span
            >They pay <b class="num">{{ sum.perPerson ? money(sum.perPerson, draft.currency) : 'nothing yet' }}</b> each</span
        ><span v-if="sum.total"
            ><b class="num">{{ money(sum.total, draft.currency) }}</b> for {{ people }}</span
        ><span v-if="profit !== null && loss === 0" class="text-brand"
            >You keep <b class="num">{{ money(profit, draft.currency) }}</b></span
        ><span v-if="loss > 0" class="font-semibold text-red" role="alert">Below your cost by {{ money(loss, draft.currency) }}</span>
    </div>
    <p class="hint mt-2">
        AI only quotes prices from the approved list for {{ nights }} nights.
        <template v-if="can('settings')"><Link :href="route('settings.show', { tab: 'pricing' })" class="link">Open prices</Link></template>
    </p>
</template>
