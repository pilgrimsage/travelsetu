<script setup>
import { computed, reactive, ref } from 'vue';
import Note from '@/components/public/Note.vue';
import Field from '@/components/ui/Field.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { addDays, symbol, today } from '@/lib/format';
import { postJson } from '@/lib/http';

/** Works on its own and inside another website, so it saves without a session. */
const props = defineProps({
    formKey: { type: String, required: true },
    open: Boolean,
    campaign: { type: Number, default: null },
    click: { type: String, default: null },
    referral: { type: String, default: null },
    friend: { type: String, default: null },
    gift: { type: String, default: null },
    hotels: { type: Array, required: true },
    trips: { type: Array, required: true },
});

const form = reactive({
    name: '',
    phone: '',
    email: '',
    destination: '',
    travel_date: '',
    nights: '',
    adults: 2,
    children: 0,
    trip_type: '',
    hotel_category: '',
    budget_per_person: '',
    requests: '',
    consent: false,
    company_website: '',
});
const errors = ref({});
const busy = ref(false);
const sent = ref(null);
const first = (key) => errors.value[key]?.[0];
const problem = ref('');
const people = computed(() => [
    ['adults', 'Adults', 1],
    ['children', 'Children', 0],
]);

async function send() {
    busy.value = true;
    errors.value = {};
    problem.value = '';
    try {
        const blank = Object.fromEntries(Object.entries(form).map(([key, value]) => [key, value === '' ? null : value]));
        sent.value = await postJson(route('public.enquiry.store', props.formKey), {
            ...blank,
            c: props.campaign,
            gclid: props.click,
            ref: props.referral,
        });
        window.scrollTo({ top: 0 });
    } catch (error) {
        errors.value = error.data?.errors ?? {};
        problem.value = Object.keys(errors.value).length ? '' : error.message;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <PublicLayout width="620px">
        <section v-if="sent" class="card text-center sm:!p-9">
            <span class="tone-green mx-auto flex size-16 items-center justify-center rounded-full"><Icon name="check" :size="34" /></span>
            <h1 class="title mt-4">Thank you, {{ sent.name.split(' ')[0] }}</h1>
            <p class="mt-2 text-ink2">We have your request and write back soon with ideas and prices.</p>
            <a v-if="sent.whatsapp" :href="sent.whatsapp" target="_blank" rel="noopener" class="btn btn-soft btn-lg mt-6"
                ><Icon name="brand-whatsapp" :size="19" />Chat with us now</a
            >
        </section>

        <section v-else-if="!open" class="card text-center sm:!p-9">
            <h1 class="title">This form is closed</h1>
            <p class="mt-2 text-ink2">Please call or write to us. We are happy to help you plan.</p>
        </section>

        <form v-else class="card sm:!p-8" novalidate @submit.prevent="send">
            <h1 class="title">Plan your trip</h1>
            <p class="mt-1 text-ink2">Tell us what you have in mind. We write back with a plan and a price.</p>
            <Note v-if="friend" icon="gift" class="mt-4"
                >{{ friend }} told you about us.{{ gift ? ` When you book, you both get ${gift}.` : ' We are glad you are here.' }}</Note
            >

            <div class="mt-6 grid gap-4 sm:grid-cols-2">
                <Field v-slot="{ id, invalid }" label="Where do you want to go?" class="sm:col-span-2" :error="first('destination')"
                    ><input
                        :id="id"
                        v-model="form.destination"
                        class="input"
                        maxlength="120"
                        placeholder="For example Bhutan or Kerala"
                        :aria-invalid="invalid"
                /></Field>
                <Field v-slot="{ id, invalid }" label="When?" optional :error="first('travel_date')"
                    ><input
                        :id="id"
                        v-model="form.travel_date"
                        type="date"
                        class="input"
                        :min="addDays(today(), 1)"
                        :aria-invalid="invalid"
                /></Field>
                <Field v-slot="{ id, invalid }" label="How many nights?" optional :error="first('nights')"
                    ><input
                        :id="id"
                        v-model.number="form.nights"
                        type="number"
                        min="1"
                        max="60"
                        inputmode="numeric"
                        class="input"
                        :aria-invalid="invalid"
                /></Field>
                <div
                    v-for="[key, label, least] in people"
                    :key="key"
                    class="flex items-center justify-between rounded-2xl border border-line px-4 py-2.5"
                >
                    <span :id="`l-${key}`" class="font-medium">{{ label }}</span>
                    <span class="flex items-center gap-2" role="group" :aria-labelledby="`l-${key}`"
                        ><button
                            type="button"
                            class="btn btn-icon btn-soft"
                            :disabled="form[key] <= least"
                            :aria-label="`Fewer ${label.toLowerCase()}`"
                            @click="form[key]--"
                        >
                            <Icon name="minus" :size="16" /></button
                        ><b class="num w-7 text-center text-[16px]" aria-live="polite">{{ form[key] }}</b
                        ><button
                            type="button"
                            class="btn btn-icon btn-soft"
                            :disabled="form[key] >= 100"
                            :aria-label="`More ${label.toLowerCase()}`"
                            @click="form[key]++"
                        >
                            <Icon name="plus" :size="16" /></button
                    ></span>
                </div>
                <Field v-slot="{ id }" label="Kind of trip" optional
                    ><select :id="id" v-model="form.trip_type" class="input">
                        <option value="">Not sure yet</option>
                        <option v-for="trip in trips" :key="trip">{{ trip }}</option>
                    </select></Field
                >
                <Field v-slot="{ id }" label="Hotels" optional
                    ><select :id="id" v-model="form.hotel_category" class="input">
                        <option value="">Not sure yet</option>
                        <option v-for="hotel in hotels" :key="hotel">{{ hotel }}</option>
                    </select></Field
                >
                <Field
                    v-slot="{ id, invalid }"
                    :label="`Budget per person in ${symbol()}`"
                    optional
                    class="sm:col-span-2"
                    :error="first('budget_per_person')"
                    ><input
                        :id="id"
                        v-model.number="form.budget_per_person"
                        type="number"
                        min="0"
                        step="1000"
                        inputmode="numeric"
                        class="input"
                        :aria-invalid="invalid"
                /></Field>
                <Field v-slot="{ id, invalid }" label="Anything we should know?" optional class="sm:col-span-2" :error="first('requests')">
                    <textarea
                        :id="id"
                        v-model="form.requests"
                        class="input"
                        rows="3"
                        maxlength="2000"
                        placeholder="Food, celebrations, small children, places you must see"
                        :aria-invalid="invalid"
                    />
                </Field>
            </div>

            <h2 class="h3 mt-7 mb-3 !text-[16px]">How do we reach you?</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <Field v-slot="{ id, invalid }" label="Your name" class="sm:col-span-2" :error="first('name')"
                    ><input :id="id" v-model="form.name" class="input" maxlength="120" autocomplete="name" :aria-invalid="invalid"
                /></Field>
                <Field v-slot="{ id, invalid }" label="Phone or WhatsApp" :error="first('phone')"
                    ><input
                        :id="id"
                        v-model="form.phone"
                        type="tel"
                        class="input"
                        maxlength="30"
                        autocomplete="tel"
                        :aria-invalid="invalid"
                /></Field>
                <Field v-slot="{ id, invalid }" label="Email" optional :error="first('email')"
                    ><input
                        :id="id"
                        v-model="form.email"
                        type="email"
                        class="input"
                        maxlength="255"
                        autocomplete="email"
                        :aria-invalid="invalid"
                /></Field>
            </div>
            <!-- Only programs fill this in. -->
            <div class="absolute left-[-9999px]" aria-hidden="true">
                <label>Company website<input v-model="form.company_website" tabindex="-1" autocomplete="off" /></label>
            </div>

            <label class="mt-5 flex items-start gap-2.5"
                ><input v-model="form.consent" type="checkbox" class="check mt-0.5 !size-5" /><span
                    >You may call or message me about this trip.</span
                ></label
            >
            <p v-if="first('consent')" class="error" role="alert">{{ first('consent') }}</p>
            <p v-if="problem || Object.keys(errors).length" class="error mt-3" role="alert">
                {{ problem || 'Please check the fields in red.' }}
            </p>
            <button type="submit" class="btn btn-cta btn-lg mt-5 w-full" :disabled="busy">{{ busy ? 'Sending…' : 'Get my plan' }}</button>
        </form>
    </PublicLayout>
</template>
