<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import Badge from '@/components/ui/Badge.vue';
import Bar from '@/components/ui/Bar.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { ask } from '@/lib/confirm';
import { ago, money, number } from '@/lib/format';
import { useSection } from '@/lib/settings';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const { form, save, error } = useSection('ai', props.desk.values);
const usual = { anthropic: 'claude-opus-5-6' };
const editing = ref(null);
const open = ref(false);
const key = useForm({ mode: 'skip', vendor: '', model: '', api_key: '', rate: 0 });
function edit(service) {
    editing.value = service;
    key.defaults({
        mode: !service.enabled ? 'skip' : service.has_key ? 'production' : 'testing',
        vendor: service.takes_key ? service.vendor : '',
        model: service.takes_key ? service.model : '',
        api_key: '',
        rate: service.rate,
    });
    key.reset();
    key.clearErrors();
    open.value = true;
}
async function saveKey() {
    const service = editing.value;
    const remove = service.has_key && key.mode === 'testing';
    if (
        remove &&
        !(await ask('Switch to testing?', {
            text: 'This deletes the saved key. You will need it again for production.',
            action: 'Delete key and test',
            danger: true,
        }))
    )
        return;
    key.transform((data) => {
        const fields = { rate: data.rate, mode: data.mode };
        if (service.key === 'whatsapp') return { rate: data.rate };
        if (!service.takes_key) return fields;
        if (data.mode === 'production') return data;
        return { ...fields, vendor: service.vendor, model: service.model, remove_key: remove };
    }).patch(route('settings.ai.update', service.id), { preserveScroll: true, onSuccess: () => (open.value = false) });
}
const patch = (service, data) =>
    router.patch(
        route('settings.ai.update', service.id),
        { rate: service.rate, ...(service.takes_key ? { vendor: service.vendor, model: service.model } : {}), ...data },
        { preserveScroll: true, preserveState: true },
    );
const test = (service) => router.post(route('settings.ai.check', service.id), {}, { preserveScroll: true, preserveState: true });
async function forget() {
    if (await ask('Delete the saved key?', { text: 'Replies go back to the simple built-in answers.', action: 'Delete', danger: true }))
        router.patch(
            route('settings.ai.update', editing.value.id),
            { rate: editing.value.rate, vendor: editing.value.vendor, model: editing.value.model, remove_key: true },
            { preserveScroll: true, onSuccess: () => (open.value = false) },
        );
}
const state = (service) =>
    !service.enabled
        ? { tone: 'gray', label: 'Skipped' }
        : service.error
          ? { tone: 'red', label: 'Needs attention' }
          : service.has_key
            ? { tone: 'green', label: 'Production' }
            : { tone: 'amber', label: service.key === 'whatsapp' ? 'Tracking' : 'Testing' };
const used = computed(() => (props.desk.values.monthly_budget ? (props.desk.month / props.desk.values.monthly_budget) * 100 : 0));
</script>

<template>
    <div class="flex flex-col gap-3">
        <section class="card card-flush">
            <div class="p-4 sm:p-5">
                <h2 class="h3">What AI does for you, and what you pay</h2>
                <p class="sub mt-0.5">
                    Bring your own key from any of these providers. Set the rate from their bill, and every cost in AI and Spend follows it.
                </p>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>What it does</th>
                            <th class="max-sm:hidden">Provider</th>
                            <th class="right max-sm:hidden">You pay</th>
                            <th class="max-sm:hidden">Status</th>
                            <th class="stay"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="service in desk.services" :key="service.id">
                            <td>
                                <b class="font-semibold">{{ service.label }}</b><span class="hint block">{{ service.use }}</span
                                ><span class="mt-1.5 flex flex-wrap items-center gap-2 text-[12px] sm:hidden"
                                    ><Badge :tone="state(service).tone">{{ state(service).label }}</Badge
                                    >{{ money(service.rate) }} per {{ service.unit }}</span
                                >
                            </td>
                            <td class="max-sm:hidden">
                                {{
                                    service.takes_key
                                        ? service.has_key
                                            ? service.vendor_name
                                            : 'Built-in answers'
                                        : service.key === 'voice'
                                          ? 'Practice voice'
                                          : 'Meta'
                                }}<span v-if="service.has_key" class="hint block">{{ service.model }}</span>
                            </td>
                            <td class="right num max-sm:hidden">
                                {{ money(service.rate) }}<span class="hint block">per {{ service.unit }}</span>
                            </td>
                            <td class="max-sm:hidden">
                                <Badge :tone="state(service).tone">{{ state(service).label }}</Badge><span
                                    v-if="service.error"
                                    class="hint mt-1 block max-w-60 !text-red"
                                    >{{ service.error }}</span
                                ><span v-else-if="service.has_key && service.checked_at" class="hint block"
                                    >Checked {{ ago(service.checked_at) }}</span
                                >
                            </td>
                            <td class="stay">
                                <div v-if="checks" class="flex items-center justify-end gap-1">
                                    <button
                                        v-if="service.has_key && service.enabled"
                                        type="button"
                                        class="btn btn-ghost btn-sm"
                                        @click="test(service)"
                                    >
                                        Test</button
                                    ><button type="button" class="btn btn-ghost btn-sm" @click="edit(service)">
                                        {{ service.key === 'whatsapp' ? 'Rate' : 'Mode and rate' }}</button
                                    ><Toggle
                                        v-if="service.key === 'whatsapp'"
                                        bare
                                        class="ml-1"
                                        :model-value="service.enabled"
                                        :label="service.label"
                                        @update:model-value="(enabled) => patch(service, { enabled })"
                                    />
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="hint flex items-start gap-1.5 border-t border-line px-5 py-3">
                <Icon name="lock" :size="14" class="mt-0.5" />Keys are stored encrypted. If a key stops working, replies wait for a person
                and you get a notice.
            </p>
        </section>
        <div class="grid items-start gap-3 lg:grid-cols-[minmax(0,1fr)_320px]">
            <SettingsCard
                title="How AI writes"
                sub="Every reply, summary and message follows this."
                :form="form"
                :disabled="!checks"
                @save="save"
            >
                <Field v-slot="{ id }" label="Tone" :error="error('tone')">
                    <textarea :id="id" v-model="form.values.tone" class="input" rows="4" maxlength="600" />
                </Field>
                <Field
                    v-slot="{ id }"
                    class="mt-4 sm:w-64"
                    label="Monthly budget for AI"
                    optional
                    :error="error('monthly_budget')"
                    hint="You see a warning in AI and Spend when you pass it."
                    ><input :id="id" v-model="form.values.monthly_budget" type="number" min="0" step="any" class="input"
                /></Field>
            </SettingsCard>
            <aside class="card">
                <h2 class="h3">This month</h2>
                <p class="mt-2 text-[26px] font-semibold tracking-tight">{{ money(desk.month) }}</p>
                <template v-if="desk.values.monthly_budget"
                    ><Bar class="mt-1" :value="used" :color="used > 100 ? 'var(--color-red)' : 'var(--g500)'" label="AI budget used" />
                    <p class="hint mt-1.5">of {{ money(desk.values.monthly_budget) }}</p></template
                >
                <p class="mt-3 border-t border-line pt-3 text-[13px]">
                    {{ number(desk.replies.used) }}{{ desk.replies.limit ? ` of ${number(desk.replies.limit)}` : '' }} AI replies used in
                    your plan.
                </p>
                <Link v-if="$page.props.auth.rights.spend" :href="route('spend')" class="link mt-2 inline-block text-[13px]"
                    >Open AI and Spend</Link
                >
            </aside>
        </div>
    </div>

    <Modal v-model:open="open" :title="editing?.label" :sub="editing?.use">
        <form id="ai-form" class="flex flex-col gap-4" @submit.prevent="saveKey">
            <Field v-if="editing && editing.key !== 'whatsapp'" v-slot="{ id }" label="Mode" :error="key.errors.mode">
                <select :id="id" v-model="key.mode" class="input">
                    <option value="testing">Testing</option>
                    <option v-if="editing.takes_key" value="production">Production</option>
                    <option value="skip">Skip</option>
                </select>
            </Field>
            <p v-if="editing?.key === 'whatsapp'" class="hint">Set WhatsApp delivery in Connections. This row tracks costs only.</p>
            <p v-else-if="key.mode === 'testing'" class="hint">Uses the built-in simulator. Delivery channels have their own modes.</p>
            <p v-else-if="key.mode === 'skip'" class="hint">Stops this service and keeps any saved key.</p>
            <template v-if="editing?.takes_key && key.mode === 'production'">
                <Field v-slot="{ id }" label="Provider" :error="key.errors.vendor"
                    ><select :id="id" v-model="key.vendor" class="input" @change="key.model = usual[key.vendor] ?? ''">
                        <option v-for="(label, code) in desk.vendors" :key="code" :value="code">{{ label }}</option>
                    </select></Field
                >
                <Field v-slot="{ id }" label="Model" :error="key.errors.model" hint="The exact name from your provider's page."
                    ><input :id="id" v-model="key.model" class="input" maxlength="80" spellcheck="false"
                /></Field>
                <Field v-slot="{ id }" label="API key" :error="key.errors.api_key" hint="It is tried once before it is saved."
                    ><input
                        :id="id"
                        v-model="key.api_key"
                        type="password"
                        class="input"
                        autocomplete="off"
                        :required="!editing.has_key"
                        :placeholder="editing.has_key ? 'Saved. Type here only to replace it' : 'Paste your key'"
                /></Field>
            </template>
            <Field v-slot="{ id }" :label="`What you pay per ${editing?.unit}`" :error="key.errors.rate"
                ><input :id="id" v-model="key.rate" type="number" min="0" step="any" class="input"
            /></Field>
        </form>
        <template #foot
            ><button v-if="editing?.has_key" type="button" class="btn btn-danger mr-auto" @click="forget">Delete the key</button
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="ai-form" class="btn btn-solid" :disabled="key.processing">
                {{ key.processing ? 'Checking' : 'Save' }}
            </button></template
        >
    </Modal>
</template>
