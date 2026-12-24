<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Field from '@/components/ui/Field.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';

defineProps({ status: { type: String, default: '' } });
const form = useForm({ email: '', password: '', remember: true });
const submit = () => form.post(route('login.store'), { onError: () => form.reset('password') });
</script>

<template>
    <Head title="Sign in" />
    <GuestLayout title="Welcome back" sub="Sign in to your agency.">
        <p v-if="status" class="mb-4 rounded-xl bg-g50 px-3.5 py-2.5 text-[13px] text-brand" role="status">{{ status }}</p>
        <form class="flex flex-col gap-4" @submit.prevent="submit">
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
            <Field v-slot="{ id, invalid }" label="Password" :error="form.errors.password"
                ><input
                    :id="id"
                    v-model="form.password"
                    type="password"
                    class="input"
                    autocomplete="current-password"
                    required
                    :aria-invalid="invalid"
            /></Field>
            <div class="flex items-center justify-between text-[13px]">
                <label class="flex items-center gap-2"
                    ><input v-model="form.remember" type="checkbox" class="check" />Keep me signed in</label
                >
                <Link :href="route('password.request')" class="link">Forgot password?</Link>
            </div>
            <button class="btn btn-cta min-h-[44px] text-[14.5px]" :disabled="form.processing">Sign in</button>
        </form>
        <template #foot
            >New here? <Link :href="route('register')" class="font-semibold text-white underline">Create your agency</Link></template
        >
    </GuestLayout>
</template>
