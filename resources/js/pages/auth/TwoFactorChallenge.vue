<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Field from '@/components/ui/Field.vue';
import GuestLayout from '@/layouts/GuestLayout.vue';

const useRecovery = ref(false);
const form = useForm({ code: '', recovery_code: '' });
function swap() {
    useRecovery.value = !useRecovery.value;
    form.reset();
    form.clearErrors();
}
</script>

<template>
    <Head title="Second step" />
    <GuestLayout
        title="One more step"
        :sub="useRecovery ? 'Type one of the backup codes you saved.' : 'Type the 6-digit code from your authenticator app.'"
    >
        <form class="flex flex-col gap-4" @submit.prevent="form.post(route('two-factor.login.store'))">
            <Field v-if="useRecovery" v-slot="{ id, invalid }" key="recovery" label="Backup code" :error="form.errors.recovery_code"
                ><input :id="id" v-model="form.recovery_code" class="input" autocomplete="one-time-code" autofocus :aria-invalid="invalid"
            /></Field>
            <Field v-else v-slot="{ id, invalid }" key="code" label="Code" :error="form.errors.code"
                ><input
                    :id="id"
                    v-model="form.code"
                    class="input text-center text-[20px] tracking-[0.4em]"
                    inputmode="numeric"
                    maxlength="6"
                    autocomplete="one-time-code"
                    autofocus
                    :aria-invalid="invalid"
            /></Field>
            <button class="btn btn-cta min-h-[44px]" :disabled="form.processing">Sign in</button>
            <button type="button" class="link text-[13px]" @click="swap">
                {{ useRecovery ? 'Use the code from my app' : 'I lost my phone, use a backup code' }}
            </button>
        </form>
    </GuestLayout>
</template>
