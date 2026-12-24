<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import ShareBox from '@/components/account/ShareBox.vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import Badge from '@/components/ui/Badge.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import FileButton from '@/components/ui/FileButton.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { can, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { fileSize, plural } from '@/lib/format';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const form = useForm({ part: 'legal', ...Object.fromEntries(Object.entries(props.desk.legal).map(([key, value]) => [key, value ?? ''])) });
const save = () =>
    form.patch(route('account.business'), {
        preserveScroll: true,
        onSuccess: () => (Object.entries(props.desk.legal).forEach(([key, value]) => (form[key] = value ?? '')), form.defaults()),
    });

const picked = ref([]);
const flip = (document) =>
    (picked.value = picked.value.includes(document.id) ? picked.value.filter((id) => id !== document.id) : [...picked.value, document.id]);
const parcel = ref([]);
const sending = ref(false);
const send = (documents) => ((parcel.value = documents), (sending.value = true));
const chosen = computed(() => props.desk.documents.filter((d) => picked.value.includes(d.id)));
const safe = computed(() => props.desk.documents.filter((d) => d.is_shared));

const adding = ref(false);
const paper = useForm({ name: '', type: 'gst', is_shared: true, file: null });
const add = () => ((adding.value = true), paper.reset(), paper.clearErrors(), (paper.name = props.desk.types.gst));
const rename = () => (
    (paper.name = props.desk.types[paper.type] === 'Other' ? '' : props.desk.types[paper.type]),
    (paper.is_shared = paper.type !== 'pan')
);
const store = () =>
    paper.post(route('account.documents.store'), { preserveScroll: true, forceFormData: true, onSuccess: () => (adding.value = false) });
const change = (document, data) =>
    router.post(
        route('account.documents.update', document.id),
        { _method: 'patch', ...data },
        { preserveScroll: true, preserveState: true, forceFormData: Boolean(data.file) },
    );
async function remove(document) {
    if (await ask(`Remove ${document.name}?`, { text: 'Links you sent to it stop working.', action: 'Remove', danger: true }))
        router.delete(route('account.documents.destroy', document.id), { preserveScroll: true, preserveState: true });
}
</script>

<template>
    <div class="grid items-start gap-3 lg:grid-cols-2">
        <SettingsCard
            title="Registration"
            sub="Printed on tax invoices and shown on your digital card."
            :form="form"
            :disabled="!checks"
            @save="save"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <Field v-slot="{ id }" label="Kind of business" optional :error="form.errors.business_type"
                    ><select :id="id" v-model="form.business_type" class="input">
                        <option value="">Not set</option>
                        <option
                            v-for="kind in [
                                'Proprietorship',
                                'Partnership',
                                'LLP',
                                'Private Limited',
                                'Public Limited',
                                'Society or trust',
                            ]"
                            :key="kind"
                        >
                            {{ kind }}
                        </option>
                    </select></Field
                >
                <Field
                    v-for="[key, label, example] in [
                        ['gstin', 'GSTIN', '22AAAAA0000A1Z5'],
                        ['pan', 'PAN', 'AAAAA0000A'],
                        ['udyam', 'Udyam (MSME)', 'UDYAM-XX-00-0000000'],
                    ]"
                    :key="key"
                    v-slot="{ id }"
                    :label="label"
                    optional
                    :error="form.errors[key]"
                    ><input :id="id" v-model="form[key]" class="input uppercase" :placeholder="example" maxlength="30"
                /></Field>
            </div>
            <h3 class="h3 mt-6 !text-[13.5px]">Trade memberships</h3>
            <p class="hint mt-0.5">They help you sell air tickets and win company trips.</p>
            <div class="mt-3 grid gap-4 sm:grid-cols-3">
                <Field
                    v-for="[key, label] in [
                        ['iata', 'IATA code'],
                        ['iato', 'IATO number'],
                        ['taai', 'TAAI number'],
                    ]"
                    :key="key"
                    v-slot="{ id }"
                    :label="label"
                    optional
                    :error="form.errors[key]"
                    ><input :id="id" v-model="form[key]" class="input" maxlength="40"
                /></Field>
            </div>
        </SettingsCard>

        <section class="card">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="h3">Papers</h2>
                    <p class="sub mt-0.5">Hotels and companies often ask for proof. Send it from here.</p>
                </div>
                <div class="flex gap-2">
                    <Menu v-if="desk.documents.length && can('inbox', MAKE)" width="250px">
                        <template #trigger="{ toggle, open }"
                            ><button
                                type="button"
                                class="btn btn-cta btn-sm"
                                aria-haspopup="menu"
                                :aria-expanded="open"
                                @click.stop="toggle"
                            >
                                <Icon name="send" :size="15" />Send<Icon name="chevron-down" :size="14" /></button
                        ></template>
                        <template #default="{ close }">
                            <button type="button" class="item" :disabled="!chosen.length" @click="(close(), send(chosen))">
                                <Icon name="check" />The ticked ones<span class="ml-auto text-mut">{{ chosen.length }}</span>
                            </button>
                            <button type="button" class="item" :disabled="!safe.length" @click="(close(), send(safe))">
                                <Icon name="shield-check" />All safe to share<span class="ml-auto text-mut">{{ safe.length }}</span>
                            </button>
                            <button v-if="checks" type="button" class="item" @click="(close(), send(desk.documents))">
                                <Icon name="files" />Everything<span class="ml-auto text-mut">{{ desk.documents.length }}</span>
                            </button>
                        </template>
                    </Menu>
                    <button v-if="checks" type="button" class="btn btn-soft btn-sm" @click="add"><Icon name="plus" :size="15" />Add</button>
                </div>
            </div>
            <ul v-if="desk.documents.length" class="mt-4 flex flex-col gap-2">
                <li
                    v-for="document in desk.documents"
                    :key="document.id"
                    class="flex items-center gap-3 rounded-2xl border border-line p-3"
                >
                    <input
                        type="checkbox"
                        class="check"
                        :checked="picked.includes(document.id)"
                        :aria-label="`Pick ${document.name}`"
                        @change="flip(document)"
                    />
                    <a :href="route('account.documents.show', document.id)" target="_blank" class="min-w-0 flex-1"
                        ><b class="block truncate text-[13px] hover:text-brand">{{ document.name }}</b
                        ><span class="hint">{{
                            [fileSize(document.size), document.sent ? `sent ${plural(document.sent, 'time')}` : null]
                                .filter(Boolean)
                                .join(', ')
                        }}</span></a
                    >
                    <Badge :tone="document.is_shared ? 'green' : 'amber'" :icon="document.is_shared ? 'shield-check' : 'lock'">{{
                        document.is_shared ? 'Safe to share' : 'Private'
                    }}</Badge>
                    <Menu width="230px">
                        <template #trigger="{ toggle, open }"
                            ><button
                                type="button"
                                class="btn btn-plain btn-icon"
                                aria-haspopup="menu"
                                :aria-expanded="open"
                                :aria-label="`More for ${document.name}`"
                                @click.stop="toggle"
                            >
                                <Icon name="dots-vertical" :size="17" /></button
                        ></template>
                        <template #default="{ close }">
                            <button v-if="can('inbox', MAKE)" type="button" class="item" @click="(close(), send([document]))">
                                <Icon name="send" />Send
                            </button>
                            <CopyButton v-if="document.link" :text="document.link" label="Copy the link" class="item" />
                            <template v-if="checks"
                                ><button
                                    type="button"
                                    class="item"
                                    @click="(close(), change(document, { is_shared: !document.is_shared }))"
                                >
                                    <Icon :name="document.is_shared ? 'lock' : 'shield-check'" />{{
                                        document.is_shared ? 'Make it private' : 'Mark as safe to share'
                                    }}</button
                                ><FileButton
                                    accept="application/pdf,image/*"
                                    :max-mb="15"
                                    class="item"
                                    @pick="(file) => (close(), change(document, { file }))"
                                    ><Icon name="refresh" />Replace the file</FileButton
                                >
                                <hr />
                                <button type="button" class="item text-red" @click="(close(), remove(document))">
                                    <Icon name="trash" />Remove
                                </button></template
                            >
                        </template>
                    </Menu>
                </li>
            </ul>
            <Empty
                v-else
                small
                icon="file-certificate"
                title="No papers yet"
                :text="
                    checks
                        ? 'Add your GST certificate first. It is the one people ask for most.'
                        : 'Someone with rights to change settings can add them.'
                "
            />
        </section>
    </div>

    <Modal v-model:open="adding" title="Add a paper" sub="A PDF or a clear photo, up to 15 MB." width="480px">
        <form id="paper-form" class="flex flex-col gap-4" @submit.prevent="store">
            <Field v-slot="{ id }" label="What is it" :error="paper.errors.type"
                ><select :id="id" v-model="paper.type" class="input" @change="rename">
                    <option v-for="(label, key) in desk.types" :key="key" :value="key">{{ label }}</option>
                </select></Field
            >
            <Field v-slot="{ id }" label="Name" :error="paper.errors.name"
                ><input :id="id" v-model="paper.name" class="input" maxlength="120"
            /></Field>
            <div>
                <FileButton accept="application/pdf,image/*" :max-mb="15" class="btn btn-ghost w-full" @pick="(file) => (paper.file = file)"
                    ><Icon name="upload" :size="16" />{{ paper.file ? paper.file.name : 'Choose the file' }}</FileButton
                >
                <p v-if="paper.errors.file" class="error">{{ paper.errors.file }}</p>
            </div>
            <Toggle
                v-model="paper.is_shared"
                label="Safe to share"
                text="Anyone with its link can open it. Keep PAN and personal papers private."
            />
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="adding = false">Cancel</button
            ><button form="paper-form" class="btn btn-solid" :disabled="!paper.file || paper.processing">Save</button></template
        >
    </Modal>
    <ShareBox v-model:open="sending" what="documents" :documents="parcel" />
</template>
