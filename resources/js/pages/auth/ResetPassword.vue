<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import Field from '@/components/ui/Field.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';

const props = defineProps({ token: { type: String, required: true }, email: { type: String, default: '' } });
const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
</script>

<template>
    <Head title="Choose a new password" />
    <GuestLayout title="Choose a new password">
        <form
            class="flex flex-col gap-4"
            @submit.prevent="form.post(route('password.update'), { onError: () => form.reset('password', 'password_confirmation') })"
        >
            <Field v-slot="{ id, invalid }" label="Email" :error="form.errors.email"
                ><input :id="id" v-model="form.email" type="email" class="input" autocomplete="username" required :aria-invalid="invalid"
            /></Field>
            <Field v-slot="{ id, invalid }" label="New password" :error="form.errors.password"
                ><input
                    :id="id"
                    v-model="form.password"
                    type="password"
                    class="input"
                    autocomplete="new-password"
                    required
                    autofocus
                    :aria-invalid="invalid"
            /></Field>
            <Field v-slot="{ id }" label="Repeat the password"
                ><input :id="id" v-model="form.password_confirmation" type="password" class="input" autocomplete="new-password" required
            /></Field>
            <button class="btn btn-cta min-h-[44px]" :disabled="form.processing">Save the new password</button>
        </form>
    </GuestLayout>
</template>
