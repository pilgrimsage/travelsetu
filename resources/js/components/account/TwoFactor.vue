<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import QrCode from '@/components/ui/QrCode.vue';
import { ask } from '@/lib/confirm';
import { deleteJson, getJson, postJson } from '@/lib/http';
import { notice } from '@/lib/notice';
import { confirmPassword } from '@/lib/password';

/** Signing in with a code from an app on the phone, next to the password. */
defineProps({ state: { type: Object, required: true } });
const open = ref(false);
const step = ref('scan');
const qr = ref('');
const secret = ref('');
const code = ref('');
const error = ref('');
const codes = ref([]);
const busy = ref(false);
const refresh = () => router.reload();

/** Run one step, and show what went wrong without closing the box. */
async function attempt(work) {
    busy.value = true;
    try {
        await work();
    } catch (problem) {
        if (open.value) error.value = problem.message;
        else notice(problem.message, 'error');
    }
    busy.value = false;
}
const start = () =>
    attempt(async () => {
        if (!(await confirmPassword())) return;
        await postJson(route('two-factor.enable'));
        [qr.value, secret.value] = [
            (await getJson(route('two-factor.qr-code'))).svg,
            (await getJson(route('two-factor.secret-key'))).secretKey,
        ];
        [step.value, code.value, error.value, open.value] = ['scan', '', '', true];
    });
const finish = () =>
    attempt(async () => {
        error.value = '';
        await postJson(route('two-factor.confirm'), { code: code.value.replace(/\s/g, '') });
        await show();
        refresh();
    });
const show = async () => {
    codes.value = await getJson(route('two-factor.recovery-codes'));
    [step.value, error.value, open.value] = ['codes', '', true];
};
const list = () => attempt(async () => (await confirmPassword()) && show());
const renew = () =>
    attempt(async () => {
        await postJson(route('two-factor.regenerate-recovery-codes'));
        codes.value = await getJson(route('two-factor.recovery-codes'));
        notice('New codes are ready. The old ones no longer work.');
    });
const stop = () =>
    attempt(async () => {
        if (
            !(await ask('Switch off the sign-in code?', {
                text: 'Your password alone will be enough to sign in.',
                action: 'Switch off',
                danger: true,
            })) ||
            !(await confirmPassword())
        )
            return;
        await deleteJson(route('two-factor.disable'));
        notice('The sign-in code is off.');
        refresh();
    });
</script>

<template>
    <section class="card">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <h2 class="h3">Sign-in code from your phone</h2>
            <Badge :tone="state.on ? 'green' : 'gray'" :icon="state.on ? 'shield-check' : 'lock'">{{ state.on ? 'On' : 'Off' }}</Badge>
        </div>
        <p class="sub mt-0.5">
            {{
                state.on
                    ? 'You type a code from your phone after your password.'
                    : "A second lock. Someone with your password still can't get in."
            }}
        </p>
        <div class="mt-3 flex flex-wrap gap-2">
            <template v-if="state.on"
                ><button type="button" class="btn btn-ghost btn-sm" :disabled="busy" @click="list">Show backup codes</button
                ><button type="button" class="btn btn-plain btn-sm" :disabled="busy" @click="stop">Switch off</button></template
            ><button v-else type="button" class="btn btn-solid btn-sm" :disabled="busy" @click="start">
                {{ state.started ? 'Finish setting it up' : 'Set it up' }}
            </button>
        </div>
    </section>

    <Modal
        v-model:open="open"
        :title="step === 'scan' ? 'Add TravelSetu to your phone' : 'Keep these backup codes'"
        :sub="
            step === 'scan'
                ? 'Use an app like Google Authenticator, Microsoft Authenticator or 1Password.'
                : 'Each one works once, for when you lose your phone.'
        "
        width="460px"
    >
        <form v-if="step === 'scan'" id="two-factor" class="flex flex-col gap-4" @submit.prevent="finish">
            <QrCode :svg="qr" label="QR code to scan with the app" class="mx-auto rounded-2xl bg-white p-3 [&>svg]:size-44" />
            <p class="hint text-center">
                No camera? Type this key: <code class="font-semibold break-all text-ink">{{ secret }}</code>
            </p>
            <Field v-slot="{ id }" label="The 6 digits the app shows now" :error="error"
                ><input
                    :id="id"
                    v-model="code"
                    class="input text-center text-lg tracking-[0.3em]"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="7"
            /></Field>
        </form>
        <template v-else
            ><ul class="grid grid-cols-2 gap-2 rounded-xl bg-soft p-4 font-mono text-[12.5px]">
                <li v-for="item in codes" :key="item">{{ item }}</li>
            </ul>
            <p v-if="error" class="error">{{ error }}</p></template
        >
        <template #foot
            ><template v-if="step === 'scan'"
                ><button type="button" class="btn btn-ghost" @click="open = false">Later</button
                ><button form="two-factor" class="btn btn-solid" :disabled="busy || code.length < 6">Switch it on</button></template
            ><template v-else
                ><button type="button" class="btn btn-plain mr-auto" :disabled="busy" @click="renew">Make new codes</button
                ><CopyButton :text="codes.join('\n')" class="btn btn-ghost" /><button
                    type="button"
                    class="btn btn-solid"
                    @click="open = false"
                >
                    I saved them
                </button></template
            ></template
        >
    </Modal>
</template>
