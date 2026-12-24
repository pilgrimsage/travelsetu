<script setup>
import { computed } from 'vue';
import MenuCard from '@/components/settings/MenuCard.vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import TermsCard from '@/components/settings/TermsCard.vue';
import Field from '@/components/ui/Field.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { ask } from '@/lib/confirm';
import { money } from '@/lib/format';
import { useSection } from '@/lib/settings';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const pay = useSection('payments', props.desk.payments);
const tax = useSection('tax', props.desk.tax);
const tcs = useSection('tcs', props.desk.tcs ?? {});
const calls = useSection('calls', props.desk.calls);
const after = useSection('aftersales', props.desk.aftersales);
const review = useSection('review_link', props.desk.review_link);
const currency = useSection('currency', props.desk.currency.value);
async function changeCurrency() {
    if (
        await ask(`Use ${currency.form.values} everywhere?`, {
            text: 'Amounts you already typed keep their number. They are not converted.',
            action: 'Change it',
        })
    )
        currency.save();
}
const days = [14, 7, 3, 1, 0];
const flip = (day) => {
    const list = pay.form.values.reminder_days;
    pay.form.values.reminder_days = list.includes(day) ? list.filter((d) => d !== day) : [...list, day];
};
const example = computed(() => {
    const { gst_percent: rate, prices_include_tax: included } = tax.form.values;
    const total = included ? 100000 : 100000 * (1 + rate / 100);

    return { total: Math.round(total), gst: Math.round(total - total / (1 + rate / 100)) };
});
// What a traveller pays on a trip abroad for this much, with and without a PAN.
const abroad = computed(() => {
    const { percent, percent_without_pan: more, on_price_with_gst: all } = tcs.form.values;
    const counted = all || !tax.form.values.enabled ? 100000 : 100000 / (1 + tax.form.values.gst_percent / 100);

    return { low: Math.round((counted * percent) / 100), high: Math.round((counted * more) / 100) };
});
</script>

<template>
    <div class="grid items-start gap-3 lg:grid-cols-2">
        <div class="flex flex-col gap-3">
            <TermsCard :terms="desk.terms" :disabled="!checks" />
            <SettingsCard
                title="Calls"
                sub="For AI calls and recordings your team uploads."
                :form="calls.form"
                :disabled="!checks"
                @save="calls.save"
            >
                <Field
                    v-slot="{ id }"
                    label="Said at the start of every call"
                    :error="calls.error('consent_line')"
                    hint="Without a yes, only the result of the call is kept."
                >
                    <textarea :id="id" v-model="calls.form.values.consent_line" class="input" rows="2" maxlength="300" />
                </Field>
                <Field
                    v-slot="{ id }"
                    class="mt-4 sm:w-64"
                    label="Delete recordings and texts after, in days"
                    :error="calls.error('keep_days')"
                    ><input :id="id" v-model="calls.form.values.keep_days" type="number" min="1" max="730" class="input"
                /></Field>
            </SettingsCard>
            <MenuCard />
        </div>
        <div class="flex flex-col gap-3">
            <SettingsCard title="Payments" sub="What a new booking starts with." :form="pay.form" :disabled="!checks" @save="pay.save">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Field v-slot="{ id }" label="Advance, in %" :error="pay.error('advance_percent')"
                        ><input :id="id" v-model="pay.form.values.advance_percent" type="number" min="1" max="100" class="input"
                    /></Field>
                    <Field v-slot="{ id }" label="Balance due, days before they leave" :error="pay.error('balance_due_days')"
                        ><input :id="id" v-model="pay.form.values.balance_due_days" type="number" min="0" max="180" class="input"
                    /></Field>
                    <Field label="Remind them before a payment is due" class="sm:col-span-2" :error="pay.error('reminder_days')"
                        ><div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="day in days"
                                :key="day"
                                type="button"
                                class="chip"
                                :class="{ on: pay.form.values.reminder_days.includes(day) }"
                                :aria-pressed="pay.form.values.reminder_days.includes(day)"
                                @click="flip(day)"
                            >
                                {{ day ? `${day} ${day === 1 ? 'day' : 'days'} before` : 'On the day' }}
                            </button>
                        </div></Field
                    >
                    <Field v-slot="{ id }" label="Line on every invoice" optional class="sm:col-span-2" :error="pay.error('invoice_terms')"
                        ><input :id="id" v-model="pay.form.values.invoice_terms" class="input" maxlength="300"
                    /></Field>
                </div>
                <div class="mt-4 grid grid-cols-3 gap-3">
                    <Field
                        v-for="(label, key) in {
                            invoice_prefix: 'Invoices start with',
                            voucher_prefix: 'Vouchers',
                            proforma_prefix: 'Proformas',
                        }"
                        :key="key"
                        v-slot="{ id }"
                        :label="label"
                        :error="pay.error(key)"
                        ><input :id="id" v-model="pay.form.values[key]" class="input uppercase" maxlength="6"
                    /></Field>
                </div>
            </SettingsCard>
            <SettingsCard
                title="GST"
                :sub="desk.gst_in_plan ? 'Used on tax invoices and in payment totals.' : 'Tax invoices are part of the Growth plan.'"
                :form="tax.form"
                :disabled="!checks"
                @save="tax.save"
            >
                <Toggle v-model="tax.form.values.enabled" label="My agency charges GST" :disabled="!checks" />
                <template v-if="tax.form.values.enabled">
                    <div class="mt-4 grid grid-cols-2 gap-4">
                        <Field v-slot="{ id }" label="GST, in %" :error="tax.error('gst_percent')"
                            ><input
                                :id="id"
                                v-model="tax.form.values.gst_percent"
                                type="number"
                                min="0"
                                max="50"
                                step="any"
                                class="input" /></Field
                        ><Field v-slot="{ id }" label="SAC code" :error="tax.error('sac')"
                            ><input :id="id" v-model="tax.form.values.sac" class="input" maxlength="8" inputmode="numeric"
                        /></Field>
                    </div>
                    <Toggle
                        v-model="tax.form.values.prices_include_tax"
                        class="mt-4"
                        label="My prices already include GST"
                        :text="`For a ${money(100000)} trip the traveller pays ${money(example.total)}, with ${money(example.gst)} GST in it.`"
                        :disabled="!checks"
                    />
                </template>
            </SettingsCard>
            <SettingsCard
                v-if="desk.tcs"
                title="TCS on trips abroad"
                sub="Income tax you collect from the traveller and pay to the government. Nepal and Bhutan count as abroad."
                :form="tcs.form"
                :disabled="!checks"
                @save="tcs.save"
            >
                <Toggle v-model="tcs.form.values.enabled" label="Collect TCS on trips abroad" :disabled="!checks" />
                <template v-if="tcs.form.values.enabled">
                    <div class="mt-4 grid grid-cols-2 gap-4">
                        <Field v-slot="{ id }" label="Rate with a PAN, in %" :error="tcs.error('percent')"
                            ><input
                                :id="id"
                                v-model="tcs.form.values.percent"
                                type="number"
                                min="0.1"
                                max="30"
                                step="any"
                                class="input" /></Field
                        ><Field v-slot="{ id }" label="Rate without a PAN, in %" :error="tcs.error('percent_without_pan')"
                            ><input
                                :id="id"
                                v-model="tcs.form.values.percent_without_pan"
                                type="number"
                                min="0.1"
                                max="30"
                                step="any"
                                class="input"
                        /></Field>
                    </div>
                    <Toggle
                        v-if="tax.form.values.enabled"
                        v-model="tcs.form.values.on_price_with_gst"
                        class="mt-4"
                        label="Work it out on the price with GST"
                        text="Switch it off to use the price before GST."
                        :disabled="!checks"
                    />
                    <p class="mt-4 rounded-2xl bg-soft px-4 py-3 text-[13px] text-ink2">
                        On a {{ money(100000) }} trip abroad the traveller pays {{ money(abroad.low) }} on top, or
                        {{ money(abroad.high) }} without a PAN.
                    </p>
                </template>
                <p class="hint mt-3">
                    {{
                        tcs.form.values.enabled
                            ? 'New bookings abroad get it on every invoice. Trips that are already booked stay as they are until you add it under Payments. Ask your accountant to confirm the rates.'
                            : 'It is off, so no invoice has TCS.'
                    }}
                </p>
            </SettingsCard>
            <SettingsCard
                title="Past travellers"
                sub="Thanks and birthday wishes don't count as offers."
                :form="after.form"
                :disabled="!checks"
                @save="after.save"
            >
                <Field v-slot="{ id }" class="sm:w-64" label="Offers a month for one person, at most" :error="after.error('max_per_month')"
                    ><input :id="id" v-model="after.form.values.max_per_month" type="number" min="0" max="10" class="input"
                /></Field>
                <Field
                    v-slot="{ id }"
                    class="mt-4"
                    label="What both get when a friend books"
                    optional
                    hint="It finishes the sentence “When they book, you both get …”. Leave it empty to promise nothing."
                    :error="after.error('friend_gift')"
                    ><input :id="id" v-model="after.form.values.friend_gift" class="input" maxlength="80" placeholder="an added night"
                /></Field>
            </SettingsCard>
            <SettingsCard
                title="Public review link"
                sub="Happy travellers are asked to share their review here, for example on Google."
                :form="review.form"
                :disabled="!checks"
                @save="review.save"
                ><Field v-slot="{ id }" label="Link" optional :error="review.form.errors.values"
                    ><input :id="id" v-model="review.form.values" type="url" class="input" maxlength="300" placeholder="https://" /></Field
            ></SettingsCard>
            <SettingsCard
                title="Home currency"
                :sub="
                    desk.currency.locked
                        ? 'It can\'t change any more, because you already have invoices in it.'
                        : 'Used for prices, invoices and reports.'
                "
                :form="currency.form"
                :disabled="!checks || desk.currency.locked"
                @save="changeCurrency"
                ><Field v-slot="{ id }" class="sm:w-72" label="Currency" :error="currency.form.errors.values"
                    ><select :id="id" v-model="currency.form.values" class="input">
                        <option v-for="(name, code) in desk.currency.options" :key="code" :value="code">{{ code }}, {{ name }}</option>
                    </select></Field
                ></SettingsCard
            >
        </div>
    </div>
</template>
