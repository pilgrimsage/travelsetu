<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { can } from '@/lib/access';
import { money } from '@/lib/format';
import { channels as names } from '@/lib/words';

const props = defineProps({
    version: { type: Object, required: true },
    lead: { type: Object, required: true },
    channels: { type: Array, required: true },
    message: { type: String, required: true },
    blockers: { type: Array, required: true },
    loss: { type: Number, default: 0 },
});
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ channel: '', text: '' });
const usable = computed(() => props.channels.filter((c) => !c.why));
watch(open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    form.text = props.message;
    form.channel = (usable.value.find((c) => c.key === props.lead.channel) ?? usable.value[0])?.key ?? '';
});
const send = () => form.post(route('itineraries.send', props.version.id), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <Modal v-model:open="open" :title="`Send to ${lead.name}`" :sub="`${version.title}, version ${version.number}`" width="540px">
        <div v-if="blockers.length" class="rounded-2xl bg-red-bg p-4 text-[13px] text-red" role="alert">
            <b>This can’t go out yet</b>
            <ul class="mt-1 list-disc pl-4">
                <li v-for="b in blockers" :key="b">{{ b }}</li>
            </ul>
        </div>
        <form v-else id="send-plan" class="flex flex-col gap-4" @submit.prevent="send">
            <Field label="Send on" :error="form.errors.channel"
                ><div class="grid gap-1.5 sm:grid-cols-2">
                    <button
                        v-for="c in channels"
                        :key="c.key"
                        type="button"
                        class="flex items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-left text-[13px] disabled:opacity-55"
                        :class="form.channel === c.key ? 'border-g500 bg-g50 font-semibold' : 'border-line'"
                        :disabled="!!c.why"
                        @click="form.channel = c.key"
                    >
                        <Icon :name="names[c.key].icon" :size="17" /><span
                            >{{ c.label }}<span v-if="c.why" class="hint block">{{ c.why }}</span></span
                        >
                    </button>
                </div></Field
            >
            <p v-if="!usable.length" class="rounded-xl bg-amber-bg px-3.5 py-2.5 text-[12.5px] text-amber">
                There is no way to reach {{ lead.name }} yet. Add a phone number or email<template v-if="can('settings')"
                    >, or <Link :href="route('settings.show', { tab: 'connections' })" class="underline">connect a channel</Link></template
                >.
            </p>
            <Field v-slot="{ id }" label="Message" :error="form.errors.text" hint="The link to the plan and the PDF are added for you.">
                <textarea :id="id" v-model="form.text" class="input" rows="5" maxlength="3000" />
            </Field>
            <p v-if="loss > 0" class="rounded-xl bg-red-bg px-3.5 py-2.5 text-[12.5px] text-red">
                <b>This is {{ money(loss, version.currency) }} below what the trip costs you.</b> You can still send it. It is written in
                the activity log.
            </p>
            <p v-if="!version.total && !loss" class="hint">The price page says “Price on request”.</p>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Close</button
            ><button v-if="!blockers.length" form="send-plan" class="btn btn-cta" :disabled="form.processing || !form.channel">
                <Icon name="send" :size="15" />Send it
            </button></template
        >
    </Modal>
</template>
