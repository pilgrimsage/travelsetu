<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CardFace from '@/components/account/CardFace.vue';
import ShareBox from '@/components/account/ShareBox.vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Field from '@/components/ui/Field.vue';
import QrCode from '@/components/ui/QrCode.vue';
import Stat from '@/components/ui/Stat.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { can, MAKE } from '@/lib/access';
import { kindOf, linkKinds } from '@/lib/card';
import { ago, number, plural } from '@/lib/format';
import { notice } from '@/lib/notice';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const form = useForm({
    tagline: props.desk.tagline ?? '',
    owner_name: props.desk.owner_name ?? '',
    show_documents: props.desk.show_documents,
    links: props.desk.links.map((link) => ({ label: '', ...link })),
});
const save = () =>
    form.patch(route('account.card'), {
        preserveScroll: true,
        onSuccess: () => ((form.links = props.desk.links.map((link) => ({ label: '', ...link }))), form.defaults()),
    });
const sending = ref(false);
const pasted = ref('');
const shown = computed(() => props.desk.preview.links.length);
function add() {
    const key = kindOf(pasted.value);
    if (!key) return notice('Paste a web address, a phone number or an email.', 'error');
    form.links = [...form.links, { key, url: pasted.value.trim(), on: true, label: '' }];
    pasted.value = '';
}
const rekey = (link) => {
    const key = kindOf(link.url);
    if (key && !(link.key === 'phone' && key === 'whatsapp') && link.key !== 'other') link.key = key;
};
function move(at, by) {
    const list = [...form.links];
    [list[at], list[at + by]] = [list[at + by], list[at]];
    form.links = list;
}
</script>

<template>
    <div class="grid items-start gap-3 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]">
        <div class="flex flex-col gap-3">
            <section class="card flex flex-wrap items-center gap-5">
                <QrCode
                    :svg="desk.qr"
                    label="QR code of your digital card"
                    class="rounded-2xl border border-line bg-white p-2 [&>svg]:size-32"
                />
                <div class="min-w-0 flex-1 basis-60">
                    <h2 class="h3">One page that shows who you are</h2>
                    <p class="sub mt-0.5">Send it when a traveller asks if you are real. No prices and no packages on it.</p>
                    <a :href="desk.url" target="_blank" rel="noopener" class="link mt-2 block truncate text-[13px]">{{ desk.url }}</a>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button v-if="can('inbox', MAKE)" type="button" class="btn btn-cta btn-sm" @click="sending = true">
                            <Icon name="send" :size="15" />Send it</button
                        ><CopyButton :text="desk.url" label="Copy link" class="btn btn-soft btn-sm" /><a
                            :href="route('account.card.qr')"
                            class="btn btn-ghost btn-sm"
                            ><Icon name="download" :size="15" />QR code</a
                        >
                    </div>
                </div>
            </section>
            <div class="grid gap-3 sm:grid-cols-3">
                <Stat label="Sent" :value="number(desk.numbers.sent)" text="To travellers" icon="send" /><Stat
                    label="Opened"
                    :value="number(desk.numbers.opened)"
                    :text="desk.numbers.opened_at ? `Last ${ago(desk.numbers.opened_at)}` : 'Nobody yet'"
                    icon="eye"
                    tone="blue"
                /><Stat
                    label="Saved your contact"
                    :value="number(desk.numbers.saved)"
                    text="On their phone"
                    icon="user-plus"
                    tone="purple"
                />
            </div>
            <p v-if="desk.numbers.clicks.length" class="hint px-1">
                Most used links: {{ desk.numbers.clicks.map((c) => `${c.label} ${c.count}`).join(', ') }}.
            </p>

            <SettingsCard
                title="What the card shows"
                :sub="`${plural(shown, 'link')} on the card now.`"
                :form="form"
                :disabled="!checks"
                @save="save"
            >
                <div class="grid gap-4 sm:grid-cols-2">
                    <Field v-slot="{ id }" label="One line about you" optional :error="form.errors.tagline"
                        ><input
                            :id="id"
                            v-model="form.tagline"
                            class="input"
                            maxlength="160"
                            placeholder="Bhutan specialists since 2014" /></Field
                    ><Field v-slot="{ id }" label="Owner's name" optional :error="form.errors.owner_name"
                        ><input :id="id" v-model="form.owner_name" class="input" maxlength="120"
                    /></Field>
                </div>
                <h3 class="label mt-5">Links</h3>
                <ul class="flex flex-col gap-2">
                    <li v-for="(link, at) in form.links" :key="at" class="rounded-2xl border border-line p-3">
                        <div class="flex items-center gap-2.5">
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-xl"
                                :class="link.on ? 'bg-g50 text-brand' : 'bg-soft text-mut'"
                                ><Icon :name="linkKinds[link.key][0]" :size="17"
                            /></span>
                            <input
                                v-model="link.label"
                                class="min-w-0 flex-1 bg-transparent text-[13px] font-semibold outline-none placeholder:text-ink"
                                :placeholder="desk.kinds[link.key]"
                                :aria-label="`Name of link ${at + 1}`"
                                maxlength="40"
                            />
                            <template v-if="checks"
                                ><button
                                    type="button"
                                    class="p-1 text-mut hover:text-ink disabled:opacity-30"
                                    :disabled="at === 0"
                                    :aria-label="`Move ${desk.kinds[link.key]} up`"
                                    @click="move(at, -1)"
                                >
                                    <Icon name="chevron-up" :size="16" /></button
                                ><button
                                    type="button"
                                    class="p-1 text-mut hover:text-ink disabled:opacity-30"
                                    :disabled="at === form.links.length - 1"
                                    :aria-label="`Move ${desk.kinds[link.key]} down`"
                                    @click="move(at, 1)"
                                >
                                    <Icon name="chevron-down" :size="16" /></button
                                ><button
                                    type="button"
                                    class="p-1 text-mut hover:text-red"
                                    :aria-label="`Remove ${desk.kinds[link.key]}`"
                                    @click="form.links = form.links.filter((_, i) => i !== at)"
                                >
                                    <Icon name="trash" :size="16" /></button
                            ></template>
                            <Toggle v-model="link.on" bare :label="`Show ${desk.kinds[link.key]}`" :disabled="!checks" />
                        </div>
                        <input
                            v-model="link.url"
                            class="input input-sm mt-2"
                            :placeholder="linkKinds[link.key][1]"
                            :aria-label="`Address of link ${at + 1}`"
                            maxlength="300"
                            @change="rekey(link)"
                        />
                        <p v-if="form.errors[`links.${at}.url`]" class="error">{{ form.errors[`links.${at}.url`] }}</p>
                    </li>
                </ul>
                <div v-if="checks && form.links.length < desk.max_links" class="mt-2 flex gap-2">
                    <input
                        v-model="pasted"
                        class="input"
                        placeholder="Paste a link, a number or an email"
                        aria-label="New link"
                        maxlength="300"
                        @keydown.enter.prevent="add"
                    /><button type="button" class="btn btn-soft" :disabled="!pasted.trim()" @click="add">
                        <Icon name="plus" :size="16" />Add
                    </button>
                </div>
                <Toggle
                    v-model="form.show_documents"
                    class="mt-5 border-t border-line pt-4"
                    label="Show my papers"
                    :text="
                        desk.shared_documents
                            ? `${plural(desk.shared_documents, 'paper')} marked as safe to share.`
                            : 'Mark a paper as safe to share under Legal and tax first.'
                    "
                    :disabled="!checks || !desk.shared_documents"
                />
            </SettingsCard>
        </div>
        <aside class="lg:sticky lg:top-20">
            <p class="eyebrow mb-2">What they see</p>
            <CardFace :card="desk.preview" class="border border-line shadow-none" :contact="`${desk.url}/contact.vcf`" />
        </aside>
    </div>
    <ShareBox v-model:open="sending" what="card" :url="desk.url" :qr="desk.qr" />
</template>
