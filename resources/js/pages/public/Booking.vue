<script setup>
import { computed, reactive, ref } from 'vue';
import TimePicker from '@/components/public/TimePicker.vue';
import Field from '@/components/ui/Field.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { dateTime, minutes as inMinutes } from '@/lib/format';
import { postJson } from '@/lib/http';

/** Works on its own and inside another website, so it saves without a session. */
const props = defineProps({
    formKey: { type: String, required: true },
    open: Boolean,
    kinds: { type: Object, default: () => ({}) },
    minutes: { type: Number, default: 30 },
    days: { type: Array, default: () => [] },
    slots: { type: Array, default: () => [] },
});

const icons = { whatsapp_call: 'brand-whatsapp', video_call: 'users', phone_call: 'phone', office_visit: 'building-store' };
const form = reactive({
    kind: Object.keys(props.kinds)[0] ?? '',
    at: null,
    name: '',
    phone: '',
    email: '',
    note: '',
    consent: false,
    company_website: '',
});
const errors = ref({});
const problem = ref('');
const busy = ref(false);
const picker = ref(null);
const booked = ref(null);
const first = (key) => errors.value[key]?.[0];
const isVisit = computed(() => form.kind === 'office_visit');

async function book() {
    busy.value = true;
    errors.value = {};
    problem.value = '';
    try {
        const { url } = await postJson(route('public.booking.store', props.formKey), {
            ...form,
            email: form.email || null,
            note: form.note || null,
        });
        // The page with the change link is private and opens in no other website.
        if (window.parent === window) location.href = url;
        else booked.value = { url, at: form.at };
    } catch (error) {
        errors.value = error.data?.errors ?? {};
        problem.value = first('form') ?? (Object.keys(errors.value).length ? '' : error.message);
        if (first('form')) picker.value?.again();
        busy.value = false;
    }
}
</script>

<template>
    <PublicLayout width="560px">
        <section v-if="!open" class="card text-center sm:!p-9">
            <h1 class="title">Booking is closed</h1>
            <p class="mt-2 text-ink2">Please call or write to us, and we find a time together.</p>
        </section>
        <section v-else-if="booked" class="card text-center sm:!p-9">
            <span class="tone-green mx-auto flex size-16 items-center justify-center rounded-full"><Icon name="check" :size="34" /></span>
            <h1 class="title mt-4">You are booked</h1>
            <p class="mt-2 text-ink2">{{ dateTime(booked.at) }}, {{ kinds[form.kind] }}. We are sending you a message about it.</p>
            <a :href="booked.url" target="_blank" rel="noopener" class="btn btn-soft btn-lg mt-6">See or change the time</a>
        </section>
        <form v-else class="card sm:!p-8" novalidate @submit.prevent="book">
            <h1 class="title">Talk to a trip planner</h1>
            <p class="mt-1 text-ink2">Free, about {{ inMinutes(minutes) }}. Pick a time that suits you.</p>

            <fieldset class="mt-6">
                <legend class="label !text-[13.5px]">How should we meet?</legend>
                <div class="grid gap-2" :class="Object.keys(kinds).length > 1 && 'sm:grid-cols-2'">
                    <button
                        v-for="(label, key) in kinds"
                        :key="key"
                        type="button"
                        class="btn btn-lg justify-start"
                        :class="form.kind === key ? 'btn-solid' : 'btn-ghost'"
                        :aria-pressed="form.kind === key"
                        @click="form.kind = key"
                    >
                        <Icon :name="icons[key]" :size="19" />{{ label }}
                    </button>
                </div>
            </fieldset>

            <div class="mt-6">
                <p class="label !text-[13.5px]">When?</p>
                <TimePicker ref="picker" v-model:at="form.at" :days="days" :slots="slots" :error="first('at')" />
            </div>

            <div class="mt-6 grid gap-4 sm:grid-cols-2">
                <Field v-slot="{ id, invalid }" label="Your name" class="sm:col-span-2" :error="first('name')"
                    ><input :id="id" v-model="form.name" class="input" maxlength="120" autocomplete="name" :aria-invalid="invalid"
                /></Field>
                <Field v-slot="{ id, invalid }" :label="isVisit ? 'Phone' : 'Phone or WhatsApp'" :error="first('phone')"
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
                <Field v-slot="{ id }" label="What is it about?" optional class="sm:col-span-2">
                    <textarea
                        :id="id"
                        v-model="form.note"
                        class="input"
                        rows="2"
                        maxlength="1000"
                        placeholder="For example Bhutan in May, two people"
                    />
                </Field>
            </div>
            <div class="absolute left-[-9999px]" aria-hidden="true">
                <label>Company website<input v-model="form.company_website" tabindex="-1" autocomplete="off" /></label>
            </div>
            <label class="mt-5 flex items-start gap-2.5"
                ><input v-model="form.consent" type="checkbox" class="check mt-0.5 !size-5" /><span
                    >You may call or message me about this.</span
                ></label
            >
            <p v-if="first('consent')" class="error" role="alert">{{ first('consent') }}</p>
            <p v-if="problem || Object.keys(errors).length" class="error mt-3" role="alert">
                {{ problem || 'Please check the fields in red.' }}
            </p>
            <button type="submit" class="btn btn-cta btn-lg mt-5 w-full" :disabled="busy || !form.at">
                {{ busy ? 'Booking…' : form.at ? `Book ${dateTime(form.at)}` : 'Pick a time first' }}
            </button>
        </form>
    </PublicLayout>
</template>
