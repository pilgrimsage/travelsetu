<script setup>
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import Modal from '@/components/ui/Modal.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { channels } from '@/lib/words';

const props = defineProps({
    lead: { type: Object, required: true },
    automations: { type: Array, required: true },
    reasons: { type: Array, required: true },
});
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ paused: false, reason: '', off: [], channels_off: [] });
watch(
    open,
    (isOpen) =>
        isOpen &&
        Object.assign(form, {
            paused: props.lead.automation.paused,
            reason: props.lead.automation.reason ?? '',
            off: [...props.lead.automation.off],
            channels_off: [...props.lead.automation.channels_off],
        }),
);
const flip = (list, key) => (form[list] = form[list].includes(key) ? form[list].filter((k) => k !== key) : [...form[list], key]);
const save = () =>
    form
        .transform((data) => ({ ...data, reason: data.paused ? data.reason || null : null }))
        .post(route('leads.automation', props.lead.id), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <Modal v-model:open="open" title="What runs by itself for this lead" side width="460px">
        <Toggle
            v-model="form.paused"
            label="Stop everything automatic"
            text="No AI reply, reminder or automatic call goes out. People can still write."
        />
        <fieldset v-if="form.paused" class="mt-4">
            <legend class="label">Why?</legend>
            <div class="flex flex-wrap gap-1.5">
                <button
                    v-for="reason in reasons"
                    :key="reason"
                    type="button"
                    class="chip"
                    :class="{ on: form.reason === reason }"
                    @click="form.reason = reason"
                >
                    {{ reason }}
                </button>
            </div>
        </fieldset>
        <template v-else>
            <h3 class="h3 mt-6 mb-1">Rules</h3>
            <div class="flex flex-col divide-y divide-line">
                <Toggle
                    v-for="a in automations"
                    :key="a.key"
                    class="py-3"
                    :model-value="a.enabled && !form.off.includes(a.key)"
                    :disabled="!a.enabled"
                    :label="a.when"
                    :text="a.enabled ? a.then : 'Switched off for the whole agency in Settings.'"
                    @update:model-value="flip('off', a.key)"
                />
            </div>
            <h3 class="h3 mt-6 mb-1">Channels AI may answer on</h3>
            <div class="flex flex-col divide-y divide-line">
                <Toggle
                    v-for="key in ['whatsapp', 'instagram', 'facebook', 'email']"
                    :key="key"
                    class="py-3"
                    :model-value="!form.channels_off.includes(key)"
                    :label="channels[key].label"
                    @update:model-value="flip('channels_off', key)"
                />
            </div>
        </template>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button type="button" class="btn btn-cta" :disabled="form.processing" @click="save">Save</button></template
        >
    </Modal>
</template>
