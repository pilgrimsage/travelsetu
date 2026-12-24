<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { can, CHECK } from '@/lib/access';
import { channels } from '@/lib/words';
import { ago } from '@/lib/format';

/** "ask" writes to the traveller about what is missing. "pack" approves and sends the travel pack. */
const props = defineProps({
    trip: { type: Object, required: true },
    readiness: { type: Object, required: true },
    data: { type: Object, default: null },
    mode: { type: String, default: 'pack' },
});
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ channel: 'whatsapp', text: '' });
const loading = ref(true);
const fill = () =>
    Object.assign(form, { channel: props.data.channels[0] ?? 'whatsapp', text: props.mode === 'ask' ? props.data.ask : props.data.text });
watch(
    open,
    (isOpen) =>
        isOpen &&
        ((loading.value = true),
        form.clearErrors(),
        router.reload({ only: ['sending'], onSuccess: fill, onFinish: () => (loading.value = false) })),
);
const stops = computed(() => props.readiness.checks.filter((c) => c.level === 'stop'));
const warns = computed(() => props.readiness.checks.filter((c) => c.level === 'warn'));
const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
const approve = () => router.post(route('documents.approve', props.trip.id), {}, { preserveScroll: true, preserveState: true });
const send = () => form.post(route(props.mode === 'ask' ? 'documents.ask' : 'documents.send', props.trip.id), options);
</script>

<template>
    <Modal
        v-model:open="open"
        :title="mode === 'ask' ? 'Ask for the missing papers' : 'Send the travel pack'"
        :sub="trip.title"
        width="580px"
    >
        <p v-if="loading || !data" class="hint">Loading…</p>
        <form v-else id="pack-form" class="flex flex-col gap-4" @submit.prevent="send">
            <template v-if="mode === 'pack'">
                <div v-if="stops.length" class="rounded-2xl bg-red-bg px-4 py-3 text-[13px] text-red">
                    <b>The pack is blocked.</b>
                    <p v-for="c in stops" :key="c.detail" class="mt-1">{{ c.title }}. {{ c.detail }}</p>
                </div>
                <div v-else-if="warns.length" class="rounded-2xl bg-amber-bg px-4 py-3 text-[13px] text-amber">
                    <b>You can send it, but look at this first.</b>
                    <p v-for="c in warns" :key="c.detail" class="mt-1">{{ c.detail }}</p>
                </div>
                <div>
                    <p class="label">In the pack</p>
                    <ul class="rows text-[13px]">
                        <li v-for="paper in data.papers" :key="paper.key">
                            <span class="flex items-center gap-2.5"
                                ><Icon name="file-text" :size="16" class="text-ink3" />{{ paper.label }}</span
                            ><a :href="paper.url" target="_blank" rel="noopener" class="link">Open</a>
                        </li>
                    </ul>
                    <p v-if="!data.papers.length" class="hint">Only the page link, because no file was uploaded yet.</p>
                    <p class="hint mt-1">Passports and IDs are never attached. Supplier papers cannot be added.</p>
                </div>
                <Field label="How"
                    ><div class="flex gap-1.5">
                        <button
                            v-for="key in data.channels"
                            :key="key"
                            type="button"
                            class="chip"
                            :class="{ on: form.channel === key }"
                            @click="form.channel = key"
                        >
                            <Icon :name="channels[key].icon" :size="14" />{{ channels[key].label }}
                        </button>
                    </div></Field
                >
            </template>
            <Field
                v-slot="{ id }"
                label="Message"
                :hint="
                    mode === 'pack'
                        ? 'The link to their trip page is added below it.'
                        : 'It has a link where they can upload photos themselves.'
                "
                :error="form.errors.text"
            >
                <textarea :id="id" v-model="form.text" class="input" :rows="mode === 'ask' ? 9 : 4" maxlength="4000" />
            </Field>
        </form>
        <template #foot>
            <span v-if="mode === 'pack' && trip.approved_at" class="hint mr-auto">Approved {{ ago(trip.approved_at) }}</span>
            <button type="button" class="btn btn-ghost" @click="open = false">Cancel</button>
            <button
                v-if="mode === 'pack' && !trip.approved_at"
                type="button"
                class="btn btn-solid"
                :disabled="stops.length > 0 || !can('documents', CHECK)"
                @click="approve"
            >
                <Icon name="shield-check" />Approve the pack
            </button>
            <button
                v-else
                form="pack-form"
                class="btn btn-cta"
                :disabled="form.processing || loading || (mode === 'pack' && stops.length > 0)"
            >
                <Icon name="send" />Send
            </button>
        </template>
    </Modal>
</template>
