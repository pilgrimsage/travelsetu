<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Field from '@/components/ui/Field.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';

defineProps({ status: { type: String, default: '' } });
const form = useForm({ email: '' });
</script>

<template>
    <Head title="Forgot password" />
    <GuestLayout title="Forgot your password?" sub="Type your email and we will send you a link to choose a new one.">
        <p v-if="status" class="mb-4 rounded-xl bg-g50 px-3.5 py-2.5 text-[13px] text-brand" role="status">{{ status }}</p>
        <form class="flex flex-col gap-4" @submit.prevent="form.post(route('password.email'))">
            <Field v-slot="{ id, invalid }" label="Email" :error="form.errors.email"
                ><input
                    :id="id"
                    v-model="form.email"
                    type="email"
                    class="input"
                    autocomplete="username"
                    required
                    autofocus
                    :aria-invalid="invalid"
            /></Field>
            <button class="btn btn-cta min-h-[44px]" :disabled="form.processing">Send the link</button>
        </form>
        <template #foot><Link :href="route('login')" class="font-semibold text-white underline">Back to sign in</Link></template>
    </GuestLayout>
</template>
