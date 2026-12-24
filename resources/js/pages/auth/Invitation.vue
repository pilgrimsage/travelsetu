<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import Field from '@/components/ui/Field.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';
import { date } from '@/lib/format';

const props = defineProps({ token: { type: String, required: true }, invitation: { type: Object, default: null } });
const form = useForm({ name: props.invitation?.name ?? '', phone: '', password: '', password_confirmation: '' });
const join = () => form.post(route('invitation.accept', props.token), { onError: () => form.reset('password', 'password_confirmation') });
</script>

<template>
    <Head title="Join your team" />
    <GuestLayout
        v-if="!invitation"
        title="This invitation has ended"
        sub="It was already used, replaced by a newer one, or is more than seven days old."
    >
        <p class="text-[14px] text-ink2">Ask the person who invited you to send a new one. If you already joined, sign in.</p>
        <Link :href="route('login')" class="btn btn-cta mt-5 w-full">Sign in</Link>
    </GuestLayout>
    <GuestLayout v-else :title="`Join ${invitation.agency}`" :sub="`You are invited as ${invitation.role}. Pick a password to start.`">
        <form class="flex flex-col gap-4" @submit.prevent="join">
            <Field v-slot="{ id }" label="Email" hint="You sign in with this address."
                ><input :id="id" :value="invitation.email" type="email" class="input" autocomplete="username" disabled
            /></Field>
            <Field v-slot="{ id, invalid }" label="Your name" :error="form.errors.name"
                ><input :id="id" v-model="form.name" class="input" maxlength="120" autocomplete="name" required :aria-invalid="invalid"
            /></Field>
            <Field v-slot="{ id, invalid }" label="Phone" optional :error="form.errors.phone"
                ><input :id="id" v-model="form.phone" type="tel" class="input" maxlength="30" autocomplete="tel" :aria-invalid="invalid"
            /></Field>
            <Field
                v-slot="{ id, invalid }"
                label="Password"
                hint="At least 10 characters, with letters and numbers."
                :error="form.errors.password"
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
            <button class="btn btn-cta btn-lg" :disabled="form.processing">{{ form.processing ? 'One moment…' : 'Join the team' }}</button>
        </form>
        <template #foot>This invitation works until {{ date(invitation.expires_at) }}.</template>
    </GuestLayout>
</template>
