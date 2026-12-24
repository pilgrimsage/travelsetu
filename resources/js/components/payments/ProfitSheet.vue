<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Empty from '@/components/ui/Empty.vue';
import { ask } from '@/lib/confirm';
import { money, symbol } from '@/lib/format';
import { itemKinds } from '@/lib/words';

/** What the trip costs, what it sells for and what the agency keeps. */
const props = defineProps({ trip: { type: Object, required: true }, profit: { type: Object, required: true } });
const form = useForm({ mode: 'package', package_cost: '', package_sell: '', items: [] });
const fill = () =>
    form
        .defaults({
            mode: props.profit.mode,
            package_cost: props.profit.package.cost ?? '',
            package_sell: props.profit.package.sell ?? '',
            items: props.profit.items.map((item) => ({ ...item })),
        })
        .reset();
fill();
// Numbers that are typed but not saved stay when something else on the page changes.
watch(
    () => props.profit,
    () => form.isDirty || fill(),
);
const lines = computed(() => props.profit.by_hand);
const sum = (rows, key) => rows.reduce((total, row) => total + Number(row[key] || 0), 0);
const cost = computed(() =>
    form.mode === 'package' ? Number(form.package_cost || 0) : sum(form.items, 'cost') + sum(lines.value, 'cost'),
);
const sell = computed(() =>
    form.mode === 'package' ? Number(form.package_sell || 0) : sum(form.items, 'sell') + sum(lines.value, 'sell'),
);
const keep = computed(() => sell.value + props.profit.extras - props.profit.refunds - cost.value);
const margin = computed(() => (sell.value > 0 ? Math.round((keep.value / sell.value) * 1000) / 10 : null));
const save = () => form.patch(route('payments.profit', props.trip.id), { preserveScroll: true });

const adding = ref(false);
const line = useForm({ label: '', cost: '', sell: '' });
const add = () =>
    line.post(route('payments.profit.lines.store', props.trip.id), {
        preserveScroll: true,
        onSuccess: () => (line.reset(), (adding.value = false), (form.mode = 'items')),
    });
async function remove(row) {
    if (await ask(`Remove ${row.label}?`, { action: 'Remove', danger: true }))
        router.delete(route('payments.profit.lines.destroy', [props.trip.id, row.id]), { preserveScroll: true });
}
const currency = computed(() => props.trip.currency);
</script>

<template>
    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_300px]">
        <section class="card card-flush">
            <header class="flex flex-wrap items-center gap-3 px-5 pt-4 pb-3">
                <div class="mr-auto">
                    <h2 class="h3">Cost and price</h2>
                    <p class="hint">Only people who may check payments see this.</p>
                </div>
                <div class="seg !shadow-none ring-1 ring-line">
                    <button type="button" :class="{ on: form.mode === 'package' }" @click="form.mode = 'package'">Whole trip</button>
                    <button type="button" :class="{ on: form.mode === 'items' }" @click="form.mode = 'items'">Item by item</button>
                </div>
            </header>
            <form id="profit-form" @submit.prevent="save">
                <div v-if="form.mode === 'package'" class="grid gap-4 px-5 pb-5 sm:grid-cols-2">
                    <label
                        ><span class="label">What the trip costs you ({{ symbol(currency) }})</span
                        ><input v-model="form.package_cost" type="number" min="0" step="any" class="input" placeholder="0"
                    /></label>
                    <label
                        ><span class="label">What you sell it for ({{ symbol(currency) }})</span
                        ><input v-model="form.package_sell" type="number" min="0" step="any" class="input"
                    /></label>
                </div>
                <template v-else>
                    <Empty
                        v-if="!form.items.length && !lines.length"
                        icon="list"
                        title="No item yet"
                        text="Items you add under Bookings show up here with their cost."
                    />
                    <div v-else class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th class="right">Costs you</th>
                                    <th class="right">You sell it for</th>
                                    <th class="right">You keep</th>
                                    <th><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="item in form.items" :key="item.id">
                                    <td>
                                        <span class="flex items-center gap-2.5"
                                            ><Icon :name="itemKinds[item.kind].icon" :size="16" class="text-ink3" /><span
                                                ><b class="block font-medium">{{ item.name }}</b
                                                ><span class="hint">{{ item.vendor ?? 'No supplier yet' }}</span></span
                                            ></span
                                        >
                                    </td>
                                    <td class="right">
                                        <input
                                            v-model="item.cost"
                                            type="number"
                                            min="0"
                                            step="any"
                                            class="input input-sm ml-auto w-28 text-right"
                                            :aria-label="`Cost of ${item.name}`"
                                        />
                                    </td>
                                    <td class="right">
                                        <input
                                            v-model="item.sell"
                                            type="number"
                                            min="0"
                                            step="any"
                                            class="input input-sm ml-auto w-28 text-right"
                                            :aria-label="`Price of ${item.name}`"
                                        />
                                    </td>
                                    <td class="right num" :class="item.sell - item.cost < 0 && 'text-red'">
                                        {{ money(item.sell - item.cost, currency) }}
                                    </td>
                                    <td />
                                </tr>
                                <tr v-for="row in lines" :key="`line-${row.id}`">
                                    <td class="font-medium">{{ row.label }}<span class="hint block">Added by hand</span></td>
                                    <td class="right num">{{ money(row.cost, currency) }}</td>
                                    <td class="right num">{{ money(row.sell, currency) }}</td>
                                    <td class="right num" :class="row.sell - row.cost < 0 && 'text-red'">
                                        {{ money(row.sell - row.cost, currency) }}
                                    </td>
                                    <td class="right">
                                        <button
                                            type="button"
                                            class="btn btn-ghost btn-icon btn-sm"
                                            :aria-label="`Remove ${row.label}`"
                                            @click="remove(row)"
                                        >
                                            <Icon name="trash" :size="14" />
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </form>
            <form
                v-if="form.mode === 'items' && adding"
                class="flex flex-wrap items-end gap-3 border-t border-line bg-soft px-5 py-4"
                @submit.prevent="add"
            >
                <label class="min-w-40 flex-1"
                    ><span class="label">What is it</span
                    ><input v-model="line.label" class="input input-sm" maxlength="160" placeholder="Guide tip, visa fee" required
                /></label>
                <label class="w-28"
                    ><span class="label">Costs you</span
                    ><input v-model="line.cost" type="number" min="0" step="any" class="input input-sm" required
                /></label>
                <label class="w-28"
                    ><span class="label">You sell it for</span
                    ><input v-model="line.sell" type="number" min="0" step="any" class="input input-sm" required
                /></label>
                <button class="btn btn-solid btn-sm" :disabled="line.processing">Add</button>
                <button type="button" class="btn btn-ghost btn-sm" @click="adding = false">Cancel</button>
            </form>
            <footer class="flex flex-wrap items-center gap-2 border-t border-line px-5 py-3">
                <button v-if="form.mode === 'items' && !adding" type="button" class="btn btn-ghost btn-sm" @click="adding = true">
                    <Icon name="plus" :size="14" />Add another line
                </button>
                <span class="hint mr-auto">{{ form.isDirty ? 'Not saved yet.' : '' }}</span>
                <button form="profit-form" class="btn btn-solid btn-sm" :disabled="!form.isDirty || form.processing">Save</button>
            </footer>
        </section>
        <section class="card">
            <p class="text-[12.5px] font-medium text-ink3">You keep</p>
            <p class="num text-[30px] leading-tight font-semibold tracking-tight" :class="cost && keep < 0 ? 'text-red' : 'text-brand'">
                {{ cost ? money(keep, currency) : 'Not known' }}
            </p>
            <p class="hint">
                {{
                    cost
                        ? margin === null
                            ? 'Add a selling price to see the margin.'
                            : `${margin}% of the price`
                        : 'Add what the trip costs you first.'
                }}
            </p>
            <ul class="rows mt-3 text-[13px]">
                <li>
                    <span class="text-ink3">Sold for</span><b class="num font-semibold">{{ money(sell, currency) }}</b>
                </li>
                <li v-if="profit.extras">
                    <span class="text-ink3">Fees and extras</span><b class="num font-semibold">{{ money(profit.extras, currency) }}</b>
                </li>
                <li v-if="profit.refunds">
                    <span class="text-ink3">Refunds and discounts</span
                    ><b class="num font-semibold text-red">{{ money(-profit.refunds, currency) }}</b>
                </li>
                <li>
                    <span class="text-ink3">Costs you</span
                    ><b class="num font-semibold" :class="!cost && 'text-mut'">{{ cost ? money(-cost, currency) : 'Not filled in' }}</b>
                </li>
            </ul>
        </section>
    </div>
</template>
