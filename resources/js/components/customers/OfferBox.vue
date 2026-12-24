<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { can, MAKE } from '@/lib/access';
import { postJson } from '@/lib/http';
import { notice } from '@/lib/notice';
import { channels } from '@/lib/words';

/** One message to one customer, with a first line that fits why you write. */
const props = defineProps({ customer: { type: Object, default: null } });
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ channel: 'whatsapp', message: '' });
const writing = ref(false);
const first = computed(() => props.customer?.name.split(' ')[0]);
const ways = computed(() => [props.customer?.phone && 'whatsapp', props.customer?.email && 'email'].filter(Boolean));
const starts = computed(() => {
    const place = props.customer?.last_destination;
    const day = props.customer?.occasion;

    return [
        day && {
            label: day.kind,
            text: `Happy ${day.kind.toLowerCase()}, ${first.value}! To celebrate, your next trip comes with a room upgrade from us. Shall I send you some ideas?`,
        },
        place && {
            label: 'New season',
            text: `Hi ${first.value}, we still talk about your ${place} trip. The new season dates are out, and people who travelled with us choose first. Where shall we take you next?`,
        },
        {
            label: 'Thank you',
            text: `Hi ${first.value}, thank you for travelling with us. As a small thank you there is an extra night waiting on your next booking. Do you have dates in mind?`,
        },
    ].filter(Boolean);
});
watch(
    open,
    (isOpen) =>
        isOpen && (form.clearErrors(), Object.assign(form, { channel: ways.value[0] ?? 'whatsapp', message: starts.value[0].text })),
);
async function write() {
    writing.value = true;
    try {
        form.message = (
            await postJson(route('aftersales.write'), {
                customer_id: props.customer.id,
                segment: props.customer.occasion ? 'occasions' : 'quiet_12',
                current: form.message,
            })
        ).text;
    } catch (error) {
        notice(error.message, 'error');
    }
    writing.value = false;
}
const send = () => form.post(route('customers.offer', props.customer.id), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <Modal v-model:open="open" title="Send an offer" :sub="customer?.name" width="520px">
        <p v-if="customer?.paused || customer?.paused_at" class="rounded-2xl bg-amber-bg px-4 py-3 text-[13px] text-amber">
            {{ customer.name }} asked not to get offers.
        </p>
        <form v-else id="offer-form" class="flex flex-col gap-4" @submit.prevent="send">
            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="start in starts"
                    :key="start.label"
                    type="button"
                    class="chip"
                    :class="{ on: form.message === start.text }"
                    @click="form.message = start.text"
                >
                    {{ start.label }}</button><button
                    v-if="can('aftersales', MAKE)"
                    type="button"
                    class="chip"
                    :disabled="writing"
                    @click="write"
                >
                    <Icon name="sparkles" :size="14" />{{ writing ? 'Writing…' : 'Write it better' }}
                </button>
            </div>
            <Field v-slot="{ id }" label="Message" :error="form.errors.message">
                <textarea :id="id" v-model="form.message" class="input" rows="6" maxlength="2000" required />
            </Field>
            <Field label="How" :error="form.errors.channel"
                ><div class="flex gap-1.5">
                    <button
                        v-for="key in ways"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: form.channel === key }"
                        @click="form.channel = key"
                    >
                        <Icon :name="channels[key].icon" :size="14" />{{ channels[key].label }}
                    </button>
                    <p v-if="!ways.length" class="error">Add a phone number or an email first.</p>
                </div></Field
            >
            <p class="hint">
                WhatsApp takes free text only when they wrote in the last 24 hours. For everyone else, use email or an after-sales message
                with an approved template.
            </p>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button
                v-if="!(customer?.paused || customer?.paused_at)"
                form="offer-form"
                class="btn btn-cta"
                :disabled="form.processing || !ways.length"
            >
                <Icon name="send" />Send
            </button></template
        >
    </Modal>
</template>
