<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { channels } from '@/lib/words';

/** Send booking details or papers to the traveller, a colleague or someone else. */
const props = defineProps({
    trip: { type: Object, required: true },
    title: { type: String, default: 'Send booking details' },
    /** {text, papers: [{key, label, group, url}], channels: []}. Loaded when the panel opens. */
    data: { type: Object, default: null },
    prop: { type: String, default: 'sending' },
    team: { type: Array, default: () => [] },
    url: { type: String, required: true },
    note: { type: String, default: '' },
    picked: { type: Array, default: null },
});
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ audience: 'traveller', channel: 'whatsapp', user_id: '', email: '', message: '', items: [] });
const loading = ref(false);
const fill = () =>
    props.data &&
    Object.assign(form, {
        audience: 'traveller',
        channel: props.data.channels[0] ?? 'whatsapp',
        user_id: props.team[0]?.id ?? '',
        email: '',
        message: props.data.text,
        items: props.picked ?? props.data.papers.map((p) => p.key),
    });
watch(open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    loading.value = true;
    router.reload({ only: [props.prop], onSuccess: fill, onFinish: () => (loading.value = false) });
});
const groups = computed(() => Object.entries(Object.groupBy(props.data?.papers ?? [], (paper) => paper.group)));
const toggle = (key) => (form.items = form.items.includes(key) ? form.items.filter((k) => k !== key) : [...form.items, key]);
const send = () => form.post(route(props.url, props.trip.id), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <Modal v-model:open="open" side :title="title" width="540px">
        <p v-if="loading || !data" class="hint">Loading…</p>
        <form v-else id="send-papers" class="flex flex-col gap-5" @submit.prevent="send">
            <p v-if="note" class="rounded-2xl bg-amber-bg px-4 py-3 text-[13px] text-amber">{{ note }}</p>
            <Field label="Who gets it"
                ><div class="seg !shadow-none ring-1 ring-line">
                    <button
                        v-for="(label, key) in { traveller: 'Traveller', team: 'A colleague', other: 'Someone else' }"
                        :key="key"
                        type="button"
                        :class="{ on: form.audience === key }"
                        @click="form.audience = key"
                    >
                        {{ label }}
                    </button>
                </div></Field
            >
            <Field v-if="form.audience === 'traveller'" label="How" :error="form.errors.channel"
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
                    <p v-if="!data.channels.length" class="error">Add a phone number or an email to the customer first.</p>
                </div></Field
            >
            <Field v-else-if="form.audience === 'team'" v-slot="{ id }" label="Colleague" :error="form.errors.user_id"
                ><select :id="id" v-model="form.user_id" class="input">
                    <option v-for="u in team" :key="u.id" :value="u.id">{{ u.name }}</option>
                </select></Field
            >
            <Field v-else v-slot="{ id }" label="Email address" :error="form.errors.email"
                ><input :id="id" v-model="form.email" type="email" class="input" placeholder="driver@example.com"
            /></Field>
            <Field v-slot="{ id }" label="Message" :error="form.errors.message">
                <textarea :id="id" v-model="form.message" class="input" rows="9" maxlength="4000" />
            </Field>
            <div>
                <p class="label">Papers that go with it</p>
                <Empty v-if="!data.papers.length" small icon="file" title="No paper yet" text="Upload tickets or make a voucher first." />
                <div v-for="[group, papers] in groups" :key="group" class="mb-3">
                    <p class="hint mb-1">{{ group }}</p>
                    <div
                        v-for="paper in papers"
                        :key="paper.key"
                        class="mb-1.5 flex items-center gap-3 rounded-xl border border-line px-3 py-2"
                    >
                        <label class="flex min-w-0 flex-1 items-center gap-2.5 text-[13px]"
                            ><input
                                type="checkbox"
                                class="check"
                                :checked="form.items.includes(paper.key)"
                                @change="toggle(paper.key)"
                            /><span class="truncate">{{ paper.label }}</span></label
                        ><a
                            :href="paper.url"
                            target="_blank"
                            rel="noopener"
                            class="btn btn-ghost btn-icon"
                            :aria-label="`Open ${paper.label}`"
                            ><Icon name="eye" :size="15"
                        /></a>
                    </div>
                </div>
            </div>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="send-papers" class="btn btn-cta" :disabled="form.processing || loading">
                <Icon name="send" />Send
            </button></template
        >
    </Modal>
</template>
