<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Field from '@/components/ui/Field.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import { money } from '@/lib/format';

const props = defineProps({
    plans: { type: Array, required: true },
    plan: { type: String, default: null },
    trialDays: { type: Number, required: true },
    legal: { type: Object, default: () => ({}) },
});
const form = useForm({
    agency_name: '',
    name: '',
    email: '',
    phone: '',
    password: '',
    password_confirmation: '',
    plan: props.plan ?? props.plans[1]?.code ?? props.plans[0]?.code,
    timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
    terms: false,
});
const submit = () => form.post(route('register.store'), { onError: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <Head title="Create your agency" />
    <GuestLayout title="Create your agency" :sub="`Free for ${trialDays} days. No card needed.`" wide>
        <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
            <Field v-slot="{ id, invalid }" class="sm:col-span-2" label="Agency name" :error="form.errors.agency_name"
                ><input
                    :id="id"
                    v-model="form.agency_name"
                    class="input"
                    autocomplete="organization"
                    required
                    autofocus
                    :aria-invalid="invalid"
            /></Field>
            <Field v-slot="{ id, invalid }" label="Your name" :error="form.errors.name"
                ><input :id="id" v-model="form.name" class="input" autocomplete="name" required :aria-invalid="invalid"
            /></Field>
            <Field v-slot="{ id, invalid }" label="Phone" optional :error="form.errors.phone"
                ><input :id="id" v-model="form.phone" type="tel" class="input" autocomplete="tel" :aria-invalid="invalid"
            /></Field>
            <Field v-slot="{ id, invalid }" class="sm:col-span-2" label="Work email" :error="form.errors.email"
                ><input :id="id" v-model="form.email" type="email" class="input" autocomplete="username" required :aria-invalid="invalid"
            /></Field>
            <Field v-slot="{ id, invalid }" label="Password" :error="form.errors.password"
                ><input
                    :id="id"
                    v-model="form.password"
                    type="password"
                    class="input"
                    autocomplete="new-password"
                    required
                    :aria-invalid="invalid"
            /></Field>
            <Field v-slot="{ id }" label="Repeat the password"
                ><input :id="id" v-model="form.password_confirmation" type="password" class="input" autocomplete="new-password" required
            /></Field>
            <fieldset class="sm:col-span-2">
                <legend class="label">Plan to try</legend>
                <div class="grid gap-2 sm:grid-cols-3">
                    <label
                        v-for="p in plans"
                        :key="p.code"
                        class="cursor-pointer rounded-2xl border p-3 transition"
                        :class="form.plan === p.code ? 'border-g500 bg-g50' : 'border-line'"
                    >
                        <input v-model="form.plan" type="radio" name="plan" :value="p.code" class="sr-only" />
                        <span class="block text-[13px] font-semibold">{{ p.name }}</span>
                        <span class="hint block">{{ money(p.price_monthly, 'INR') }} a month</span>
                    </label>
                </div>
                <p v-if="form.errors.plan" class="error">{{ form.errors.plan }}</p>
            </fieldset>
            <div class="sm:col-span-2">
                <label class="flex items-start gap-2 text-[13px]"
                    ><input v-model="form.terms" type="checkbox" class="check mt-0.5" /><span
                        >I accept the
                        <component
                            :is="legal.terms ? 'a' : 'span'"
                            :href="legal.terms"
                            target="_blank"
                            rel="noopener"
                            :class="legal.terms && 'link'"
                            >terms of service</component
                        >
                        and the
                        <component
                            :is="legal.privacy ? 'a' : 'span'"
                            :href="legal.privacy"
                            target="_blank"
                            rel="noopener"
                            :class="legal.privacy && 'link'"
                            >privacy policy</component
                        >.</span
                    ></label
                >
                <p v-if="form.errors.terms" class="error">{{ form.errors.terms }}</p>
            </div>
            <button class="btn btn-cta min-h-[44px] text-[14.5px] sm:col-span-2" :disabled="form.processing">Start my free trial</button>
        </form>
        <template #foot
            >Already have an account? <Link :href="route('login')" class="font-semibold text-white underline">Sign in</Link></template
        >
    </GuestLayout>
</template>
