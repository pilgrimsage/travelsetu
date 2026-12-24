<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Field from '@/components/ui/Field.vue';
import LeadPicker from '@/components/ui/LeadPicker.vue';
import Modal from '@/components/ui/Modal.vue';
import QrCode from '@/components/ui/QrCode.vue';
import { getJson } from '@/lib/http';
import { notice } from '@/lib/notice';

/** Sends the card, business papers or bank details to people in TravelSetu, or to someone new. */
const props = defineProps({
    what: { type: String, required: true },
    url: { type: String, default: '' },
    qr: { type: String, default: '' },
    documents: { type: Array, default: () => [] },
    bank: { type: Object, default: null },
});
const open = defineModel('open', { type: Boolean, default: false });
const texts = {
    card: ['Send your card', 'Here is everything about us on one page.'],
    documents: ['Send documents', 'Here are the papers you asked for.'],
    bank: ['Send bank details', 'Here are our bank details for your payment.'],
};
const where = ref('leads');
const people = ref([]);
const details = ref('');
const form = useForm({ what: '', note: '', documents: [], bank: null, leads: [], customers: [], outsider: null });
const isPrivate = computed(() => props.documents.some((document) => !document.is_shared));
watch(open, async (isOpen) => {
    if (!isOpen) return;
    form.reset();
    form.clearErrors();
    Object.assign(form, {
        what: props.what,
        note: texts[props.what][1],
        documents: props.documents.map((d) => d.id),
        bank: props.bank?.id ?? null,
        outsider: null,
    });
    [where.value, people.value, details.value] = ['leads', [], ''];
    if (props.bank) {
        try {
            details.value = (await getJson(route('account.banks.show', props.bank.id))).text;
        } catch (error) {
            notice(error.message, 'error');
        }
    }
});
watch(where, (value) => (form.outsider = value === 'new' ? { channel: 'whatsapp', address: '', name: '' } : null));
const add = (person) =>
    person &&
    !people.value.some((p) => p.id === person.id && p.kind === where.value) &&
    people.value.push({ ...person, kind: where.value });
const drop = (at) => people.value.splice(at, 1);
const ready = computed(() => people.value.length > 0 || Boolean(form.outsider?.address.trim()));
function send() {
    form.transform((data) => ({
        ...data,
        leads: people.value.filter((p) => p.kind === 'leads').map((p) => p.id),
        customers: people.value.filter((p) => p.kind === 'customers').map((p) => p.id),
        outsider: data.outsider?.address.trim() ? data.outsider : null,
    })).post(route('account.send'), { preserveScroll: true, preserveState: true, onSuccess: () => (open.value = false) });
}
</script>

<template>
    <Modal
        v-model:open="open"
        :title="texts[what][0]"
        sub="It goes out on the channel they already use with you, and shows up in the inbox."
        width="560px"
    >
        <form id="share-form" class="flex flex-col gap-4" @submit.prevent="send">
            <div v-if="what === 'card'" class="grid grid-cols-2 gap-2" role="radiogroup" aria-label="What to send">
                <button
                    v-for="([label, text, icon], key) in {
                        card: ['A link', 'Best in a chat', 'link'],
                        qr: ['A QR code', 'For print or a shop window', 'qrcode'],
                    }"
                    :key="key"
                    type="button"
                    role="radio"
                    :aria-checked="form.what === key"
                    class="flex items-center gap-3 rounded-2xl border p-3 text-left"
                    :class="form.what === key ? 'border-g500 bg-g50' : 'border-line hover:bg-soft'"
                    @click="form.what = key"
                >
                    <Icon :name="icon" :size="19" class="text-brand" /><span
                        ><b class="block text-[13px]">{{ label }}</b
                        ><span class="hint">{{ text }}</span></span
                    >
                </button>
            </div>

            <div>
                <p class="label">Who gets it</p>
                <div class="seg mb-2 w-full" role="group" aria-label="Who gets it">
                    <button
                        v-for="(label, key) in { leads: 'Leads', customers: 'Customers', new: 'Someone new' }"
                        :key="key"
                        type="button"
                        class="flex-1"
                        :class="{ on: where === key }"
                        :aria-pressed="where === key"
                        @click="where = key"
                    >
                        {{ label }}
                    </button>
                </div>
                <ul v-if="people.length" class="mb-2 flex flex-wrap gap-1.5">
                    <li v-for="(person, at) in people" :key="`${person.kind}${person.id}`" class="badge tone-green">
                        {{ person.name
                        }}<button type="button" :aria-label="`Remove ${person.name}`" @click="drop(at)">
                            <Icon name="x" :size="12" />
                        </button>
                    </li>
                </ul>
                <LeadPicker v-if="where !== 'new'" :key="where" :open="false" :source="`lookup.${where}`" @pick="add" />
                <div v-else class="grid gap-3 sm:grid-cols-2">
                    <Field v-slot="{ id }" label="Send it on"
                        ><select :id="id" v-model="form.outsider.channel" class="input">
                            <option value="whatsapp">WhatsApp</option>
                            <option value="email">Email</option>
                        </select></Field
                    >
                    <Field
                        v-slot="{ id }"
                        :label="form.outsider.channel === 'email' ? 'Email address' : 'Phone number'"
                        :error="form.errors['outsider.address']"
                        ><input
                            :id="id"
                            v-model="form.outsider.address"
                            class="input"
                            :type="form.outsider.channel === 'email' ? 'email' : 'tel'"
                            :placeholder="form.outsider.channel === 'email' ? 'name@company.com' : '+91 90000 00000'"
                    /></Field>
                    <Field v-slot="{ id }" label="Name" optional class="sm:col-span-2"
                        ><input :id="id" v-model="form.outsider.name" class="input" maxlength="120"
                    /></Field>
                </div>
            </div>

            <Field v-slot="{ id }" label="Your message" :error="form.errors.note">
                <textarea :id="id" v-model="form.note" class="input grows !min-h-0" rows="2" maxlength="600" />
            </Field>
            <div class="rounded-2xl bg-soft p-3.5 text-[13px]">
                <p class="hint mb-1">Added below your message</p>
                <p v-if="what === 'card'" class="break-all text-brand">{{ url }}</p>
                <QrCode v-if="what === 'card' && form.what === 'qr'" :svg="qr" class="mt-2 w-fit rounded-xl bg-white p-2 [&>svg]:size-24" />
                <ul v-if="what === 'documents'">
                    <li v-for="document in documents" :key="document.id" class="flex items-center gap-2 py-0.5">
                        <Icon :name="document.is_shared ? 'file' : 'lock'" :size="15" class="text-ink3" />{{ document.name }}
                    </li>
                </ul>
                <p v-if="what === 'bank'" class="whitespace-pre-line">{{ details }}</p>
            </div>
            <p v-if="what === 'documents' && isPrivate" class="rounded-xl bg-amber-bg px-3.5 py-2.5 text-[12.5px]">
                <b>This includes a private document.</b> Personal and financial papers can be misused. Be sure who is asking.
            </p>
            <p v-if="what === 'bank'" class="rounded-xl bg-amber-bg px-3.5 py-2.5 text-[12.5px]">
                <b>Check the account number.</b> Changed bank details are the most common payment fraud in travel, so the message asks them
                to call you before they pay.
            </p>
        </form>
        <template #foot
            ><CopyButton v-if="what === 'card'" :text="url" label="Copy the link" class="btn btn-plain mr-auto" /><CopyButton
                v-if="what === 'bank' && details"
                :text="details"
                class="btn btn-plain mr-auto"
            /><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="share-form" class="btn btn-cta" :disabled="!ready || form.processing">
                <Icon name="send" :size="15" />Send
            </button></template
        >
    </Modal>
</template>
