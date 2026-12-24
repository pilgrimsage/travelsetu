<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import Field from '@/components/ui/Field.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';

const form = useForm({ password: '' });
</script>

<template>
    <Head title="Confirm your password" />
    <GuestLayout title="Is it you?" sub="Please type your password again before you change how you sign in.">
        <form class="flex flex-col gap-4" @submit.prevent="form.post(route('password.confirm.store'), { onFinish: () => form.reset() })">
            <Field v-slot="{ id, invalid }" label="Password" :error="form.errors.password"
                ><input
                    :id="id"
                    v-model="form.password"
                    type="password"
                    class="input"
                    autocomplete="current-password"
                    required
                    autofocus
                    :aria-invalid="invalid"
            /></Field>
            <button class="btn btn-cta min-h-[44px]" :disabled="form.processing">Continue</button>
        </form>
    </GuestLayout>
</template>
