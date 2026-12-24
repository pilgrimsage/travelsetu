<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';
import Field from '@/components/ui/Field.vue';

/** The closed door of a trip page. It opens with a code we send to the traveller. */
const props = defineProps({ token: { type: String, required: true } });
const page = usePage();
const sentTo = ref(null);
const practiceCode = ref(null);
const code = ref('');
const busy = ref('');
const wait = ref(0);
let timer = null;

function countDown() {
    clearInterval(timer);
    wait.value = 30;
    timer = setInterval(() => --wait.value <= 0 && clearInterval(timer), 1000);
}
onBeforeUnmount(() => clearInterval(timer));

function send() {
    busy.value = 'send';
    router.post(
        route('public.trip.code', props.token),
        {},
        {
            preserveState: true,
            onSuccess: ({ props: { flash } }) => {
                if (!flash.data?.sent_to) return;
                sentTo.value = flash.data.sent_to;
                practiceCode.value = flash.data.code;
                code.value = '';
                countDown();
            },
            onFinish: () => (busy.value = ''),
        },
    );
}
function open() {
    busy.value = 'open';
    router.post(route('public.trip.verify', props.token), { code: code.value }, { preserveState: true, onFinish: () => (busy.value = '') });
}
const error = computed(() => page.props.errors.code ?? page.props.errors.form);
</script>

<template>
    <section class="card mx-auto max-w-[440px] text-center sm:!p-8">
        <span class="tone-green mx-auto flex size-14 items-center justify-center rounded-2xl"><Icon name="lock" :size="26" /></span>
        <h1 class="title mt-4">Your trip page</h1>
        <template v-if="!sentTo">
            <p class="mt-2 text-ink2">
                Your plan, bookings, payments and papers are in here. To keep them private, we send a code to the number or email you gave
                us.
            </p>
            <button type="button" class="btn btn-cta btn-lg mt-6 w-full" :disabled="busy !== ''" @click="send">
                {{ busy ? 'Sending…' : 'Send me the code' }}
            </button>
        </template>
        <form v-else @submit.prevent="open">
            <p class="mt-2 text-ink2">We sent a 6 digit code by {{ sentTo }}. It works for ten minutes.</p>
            <p v-if="practiceCode" class="mt-4 rounded-xl bg-amber-bg px-4 py-3 text-[13px]">
                Practice mode sends no real messages. Your code is <b class="num">{{ practiceCode }}</b>.
            </p>
            <Field v-slot="{ id }" label="Code" class="mt-5 text-left"
                ><input
                    :id="id"
                    v-model="code"
                    class="input num !min-h-13 text-center !text-[24px] tracking-[0.35em]"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    maxlength="7"
                    autofocus
            /></Field>
            <button type="submit" class="btn btn-cta btn-lg mt-4 w-full" :disabled="busy !== '' || code.replace(/\D/g, '').length !== 6">
                {{ busy === 'open' ? 'Opening…' : 'Open my trip' }}
            </button>
            <button type="button" class="btn btn-plain mt-2" :disabled="busy !== '' || wait > 0" @click="send">
                {{ wait > 0 ? `Send a new code in ${wait} seconds` : 'Send a new code' }}
            </button>
        </form>
        <p v-if="error" class="error mt-3" role="alert">{{ error }}</p>
    </section>
</template>
