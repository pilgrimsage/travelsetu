<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Field from '@/components/ui/Field.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';

defineProps({
    status: { type: String, default: '' },
    email: { type: String, required: true },
    testLink: { type: String, default: null },
});
const form = useForm({});
const address = useForm({ email: '', password: '' });
const fixing = ref(false);
const change = () =>
    address.put(route('verification.address'), {
        onSuccess: () => (address.reset(), (fixing.value = false)),
        onError: () => address.reset('password'),
    });
</script>

<template>
    <Head title="Confirm your email" />
    <GuestLayout
        :title="testLink ? 'Open your test agency' : 'Check your email'"
        :sub="testLink ? 'No email is needed. This test link expires in 10 minutes.' : `We sent a link to ${email}. Open it to confirm your address and start working.`"
    >
        <a v-if="testLink" :href="testLink" class="btn btn-cta min-h-[44px] w-full">Verify and open test agency</a>
        <template v-else>
            <p v-if="status === 'verification-link-sent'" class="mb-4 rounded-xl bg-g50 px-3.5 py-2.5 text-[13px] text-brand" role="status">
                A new link is on its way.
            </p>
            <form @submit.prevent="form.post(route('verification.send'))">
                <button class="btn btn-cta min-h-[44px] w-full" :disabled="form.processing">Send the link again</button>
            </form>
            <p v-if="!fixing" class="mt-4 text-center">
                <button type="button" class="link text-[13px]" @click="fixing = true">This is not my address</button>
            </p>
            <form v-else class="mt-5 flex flex-col gap-4 border-t border-line pt-5" @submit.prevent="change">
                <Field v-slot="{ id, invalid }" label="The right address" :error="address.errors.email"
                    ><input
                        :id="id"
                        v-model="address.email"
                        type="email"
                        class="input"
                        autocomplete="username"
                        required
                        :aria-invalid="invalid"
                /></Field>
                <Field v-slot="{ id, invalid }" label="Your password" :error="address.errors.password"
                    ><input
                        :id="id"
                        v-model="address.password"
                        type="password"
                        class="input"
                        autocomplete="current-password"
                        required
                        :aria-invalid="invalid"
                /></Field>
                <button class="btn btn-ghost min-h-[44px]" :disabled="address.processing">Send the link there</button>
            </form>
        </template>
        <template #foot
            ><Link :href="route('logout')" method="post" as="button" class="font-semibold text-white underline">Sign out</Link></template
        >
    </GuestLayout>
</template>
