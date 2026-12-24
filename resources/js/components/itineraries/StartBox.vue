<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import LeadPicker from '@/components/ui/LeadPicker.vue';
import Modal from '@/components/ui/Modal.vue';

/** Use a ready plan for somebody: a lead you have, or a new contact. */
const props = defineProps({ plan: { type: Object, default: null } });
const open = defineModel('open', { type: Boolean, default: false });
const isNew = ref(false);
const lead = ref(null);
const templateId = ref(null);
const form = useForm({
    template_id: null,
    lead_id: null,
    contact: { name: '', phone: '', email: '', travel_date: '', adults: 2, children: 0 },
});
watch(open, (isOpen) => {
    if (!isOpen) return;
    form.reset();
    form.clearErrors();
    isNew.value = false;
    lead.value = null;
    templateId.value = props.plan?.lengths?.[0]?.id ?? props.plan?.id;
});
function pick(item) {
    lead.value = item;
    const fits = props.plan?.lengths?.find((l) => l.nights === item?.nights);
    if (fits) templateId.value = fits.id;
}
const start = () =>
    form
        .transform((data) => ({
            template_id: templateId.value,
            ...(isNew.value ? { contact: data.contact } : { lead_id: lead.value?.id }),
        }))
        .post(route('itineraries.start'));
</script>

<template>
    <Modal
        v-model:open="open"
        :title="`Use ${plan?.name ?? 'this plan'}`"
        sub="It becomes a copy for one traveller. The master does not change."
        width="520px"
    >
        <form id="start-plan" class="flex flex-col gap-4" @submit.prevent="start">
            <Field v-if="plan?.lengths?.length > 1" label="How long"
                ><div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="l in plan.lengths"
                        :key="l.id"
                        type="button"
                        class="chip"
                        :class="{ on: templateId === l.id }"
                        @click="templateId = l.id"
                    >
                        {{ l.label }}
                    </button>
                </div></Field
            >
            <div class="seg !shadow-none ring-1 ring-line">
                <button type="button" :class="{ on: !isNew }" @click="isNew = false">A lead you have</button
                ><button type="button" :class="{ on: isNew }" @click="isNew = true">New contact</button>
            </div>
            <div v-if="!isNew">
                <LeadPicker :picked="lead" @pick="pick" />
                <p v-if="form.errors.lead_id" class="error">{{ form.errors.lead_id }}</p>
            </div>
            <div v-else class="grid grid-cols-2 gap-3">
                <Field v-slot="{ id }" class="col-span-2" label="Name" :error="form.errors['contact.name']"
                    ><input :id="id" v-model="form.contact.name" class="input" required maxlength="120"
                /></Field>
                <Field v-slot="{ id }" class="max-sm:col-span-2" label="WhatsApp or phone" :error="form.errors['contact.phone']"
                    ><input :id="id" v-model="form.contact.phone" type="tel" class="input" placeholder="+91"
                /></Field>
                <Field v-slot="{ id }" class="max-sm:col-span-2" label="Email" optional :error="form.errors['contact.email']"
                    ><input :id="id" v-model="form.contact.email" type="email" class="input"
                /></Field>
                <Field v-slot="{ id }" class="col-span-2" label="Travel date" optional
                    ><input :id="id" v-model="form.contact.travel_date" type="date" class="input"
                /></Field>
                <Field v-slot="{ id }" label="Adults"
                    ><input :id="id" v-model.number="form.contact.adults" type="number" min="1" class="input"
                /></Field>
                <Field v-slot="{ id }" label="Children"
                    ><input :id="id" v-model.number="form.contact.children" type="number" min="0" class="input"
                /></Field>
                <p class="hint col-span-2">They are added to Leads as well.</p>
            </div>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="start-plan" class="btn btn-cta" :disabled="form.processing || (!isNew && !lead)">
                Open their copy<Icon name="arrow-right" :size="15" /></button
        ></template>
    </Modal>
</template>
