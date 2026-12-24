<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { itemPlace, itemLine } from '@/lib/items';
import { people } from '@/lib/format';

const props = defineProps({
    trip: { type: Object, required: true },
    item: { type: Object, default: null },
    agency: { type: String, default: '' },
});
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ email: '', text: '' });
const text = computed(
    () =>
        `Hello,\n\nPlease confirm this booking for ${people(props.trip.adults, props.trip.children)}.\n\n${props.item?.name}\n${[props.item && itemPlace(props.item), props.item && itemLine(props.item)].filter(Boolean).join('\n')}\n\nPlease reply with the booking reference and your best net rate.\n\nThank you,\n${props.agency}`,
);
watch(open, (isOpen) => isOpen && Object.assign(form, { email: props.item.vendor_email ?? '', text: text.value }));
const send = () =>
    form.post(route('bookings.items.ask', [props.trip.id, props.item.id]), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <Modal v-model:open="open" title="Ask the supplier" :sub="item?.name" width="560px">
        <form id="ask-form" class="flex flex-col gap-4" @submit.prevent="send">
            <Field v-slot="{ id }" label="Email" :error="form.errors.email"
                ><input :id="id" v-model="form.email" type="email" class="input" required
            /></Field>
            <Field v-slot="{ id }" label="Message" hint="It has no selling price and no traveller phone number." :error="form.errors.text">
                <textarea :id="id" v-model="form.text" class="input" rows="12" maxlength="4000" required />
            </Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="ask-form" class="btn btn-cta" :disabled="form.processing"><Icon name="send" />Send</button></template
        >
    </Modal>
</template>
