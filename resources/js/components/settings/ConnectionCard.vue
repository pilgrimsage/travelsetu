<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Field from '@/components/ui/Field.vue';
import FileButton from '@/components/ui/FileButton.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { ask } from '@/lib/confirm';
import { connectionStatus, providers } from '@/lib/connections';
import { ago } from '@/lib/format';

/** An account the agency connects with its own keys. Keys are typed here and never shown again. */
const props = defineProps({ card: { type: Object, required: true }, disabled: Boolean });
const look = computed(() => providers[props.card.provider]);
const status = computed(() => connectionStatus[props.card.status]);
const isOn = computed(() => ['connected', 'error'].includes(props.card.status));
const editing = ref(false);
const helping = ref(false);
const showing = ref(false);
const busy = ref(false);
const blank = () => Object.fromEntries(props.card.fields.map((field) => [field.key, field.value]));
const form = useForm(blank());
const open = () => (form.defaults(blank()), form.reset(), form.clearErrors(), (editing.value = true));
const save = () =>
    form
        .transform((fields) => ({ ...fields, mode: 'production' }))
        .post(route('settings.integrations.connect', props.card.id), { preserveScroll: true, onSuccess: () => (editing.value = false) });
const send = (method, name, data = {}) =>
    router.visit(route(name, props.card.id), {
        method,
        data,
        preserveScroll: true,
        preserveState: true,
        onStart: () => (busy.value = true),
        onFinish: () => (busy.value = false),
    });
const practise = () => send('post', 'settings.integrations.connect', { mode: 'testing' });
const readFile = async (key, file) => (form[key] = await file.text());
async function off() {
    const text = isOn.value
        ? (look.value.off ?? 'The saved keys are deleted. Messages and payments through it stop until you connect it again.')
        : 'You can switch it on again at any time.';
    if (await ask(`Skip ${props.card.name}?`, { text, action: 'Skip', danger: true })) send('delete', 'settings.integrations.disconnect');
}
</script>

<template>
    <article class="card flex flex-col" :aria-label="card.name">
        <header class="flex items-start gap-3">
            <span class="flex size-10 shrink-0 items-center justify-center rounded-xl" :class="`tone-${look.tone}`"
                ><Icon :name="look.icon" :size="20"
            /></span>
            <div class="min-w-0 flex-1">
                <div class="flex items-start justify-between gap-3">
                    <h3 class="h3">{{ card.name }}</h3>
                    <Badge :tone="status.tone" :icon="status.icon" class="shrink-0">{{ status.label }}</Badge>
                </div>
                <p class="hint mt-0.5">{{ look.text }}</p>
            </div>
        </header>

        <p v-if="card.error && isOn" class="mt-3 rounded-xl bg-red-bg px-3 py-2 text-[12.5px] text-red" role="alert">{{ card.error }}</p>

        <form v-if="editing" class="mt-4 flex flex-col gap-3" @submit.prevent="save">
            <Field
                v-for="field in card.fields"
                :key="field.key"
                v-slot="{ id, invalid }"
                :label="field.label"
                :hint="field.hint"
                :optional="field.optional"
                :error="form.errors[field.key]"
            >
                <span class="flex gap-2">
                    <input
                        :id="id"
                        v-model="form[field.key]"
                        :type="field.secret ? 'password' : 'text'"
                        class="input min-w-0 flex-1"
                        :placeholder="
                            field.secret && field.saved
                                ? 'Saved. Type here only to replace it'
                                : field.file
                                  ? 'Choose the file, or paste what is in it'
                                  : ''
                        "
                        autocomplete="off"
                        spellcheck="false"
                        :aria-invalid="invalid"
                    /><FileButton
                        v-if="field.file"
                        accept=".json,application/json"
                        class="btn btn-ghost"
                        @pick="readFile(field.key, $event)"
                        >Choose the file</FileButton
                    >
                </span>
            </Field>
            <div v-if="look.steps">
                <button type="button" class="link text-[12.5px]" :aria-expanded="helping" @click="helping = !helping">
                    Where do I find these?
                </button>
                <ol
                    v-if="helping"
                    class="mt-2 flex list-decimal flex-col gap-1.5 rounded-xl bg-soft px-3 py-2.5 pl-8 text-[12.5px] text-ink2"
                >
                    <li v-for="step in look.steps" :key="step">{{ step }}</li>
                    <li v-if="look.docs" class="-ml-5 list-none">
                        <a :href="look.docs" target="_blank" rel="noopener" class="link"
                            >Official guide<Icon name="external-link" :size="13" class="ml-1 inline"
                        /></a>
                    </li>
                </ol>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button class="btn btn-solid btn-sm" :disabled="form.processing">
                    {{ form.processing ? 'Checking the keys' : 'Check and connect' }}</button><button
                    type="button"
                    class="btn btn-ghost btn-sm"
                    @click="editing = false"
                >
                    Cancel
                </button>
            </div>
        </form>

        <template v-else>
            <dl v-if="isOn" class="mt-4 flex flex-col gap-1.5 text-[12.5px]">
                <div v-for="field in card.fields.filter((f) => !f.secret && f.value)" :key="field.key" class="flex justify-between gap-3">
                    <dt class="text-ink3">{{ field.label }}</dt>
                    <dd class="truncate font-medium">{{ field.value }}</dd>
                </div>
            </dl>
            <div v-if="card.webhook && isOn" class="mt-3 rounded-xl bg-soft px-3 py-2.5 text-[12.5px] text-ink2">
                <p v-if="card.webhook.arrived_at || look.isOptional" class="flex items-start gap-1.5">
                    <Icon v-if="card.webhook.arrived_at" name="check" :size="14" class="mt-0.5 text-g600" />
                    <span class="flex-1">{{ card.webhook.arrived_at ? `News from ${card.name} arrives here.` : look.listen }}</span>
                    <button type="button" class="link shrink-0" :aria-expanded="showing" @click="showing = !showing">
                        {{ showing ? 'Hide' : 'Show the address' }}
                    </button>
                </p>
                <p v-else><b>One more step.</b> {{ look.listen }} This box closes when the first news arrives.</p>
                <template v-if="showing || !(card.webhook.arrived_at || look.isOptional)">
                    <div
                        v-for="value in [card.webhook.url, card.webhook.token].filter(Boolean)"
                        :key="value"
                        class="mt-2 flex items-center gap-2"
                    >
                        <code class="min-w-0 flex-1 truncate text-[11.5px]">{{ value }}</code><CopyButton
                            :text="value"
                            class="btn btn-ghost btn-sm"
                        />
                    </div>
                </template>
            </div>
            <div v-if="card.mailbox" class="mt-3 rounded-xl bg-soft px-3 py-2.5 text-[12.5px] text-ink2">
                <template v-if="card.mailbox.is_read">
                    <p class="flex items-start gap-1.5">
                        <Icon name="check" :size="14" class="mt-0.5 text-g600" />
                        <span
                            >Answers from people you know arrive in the inbox.
                            {{
                                card.mailbox.read_at ? `Last look ${ago(card.mailbox.read_at)}.` : 'The first look is within 5 minutes.'
                            }}</span
                        >
                    </p>
                    <Toggle
                        class="mt-2.5"
                        :model-value="card.mailbox.new_people"
                        :disabled="disabled || busy"
                        label="Make a lead of everyone who writes for the first time"
                        text="Good for an address that only gets enquiries."
                        @update:model-value="(on) => send('patch', 'settings.integrations.new-people', { on })"
                    />
                </template>
                <p v-else>Answers stay in your own mailbox. To see them here too, open Change keys and fill in the IMAP host.</p>
            </div>
            <div
                v-if="card.wording && card.wording.state !== 'approved'"
                class="mt-3 rounded-xl bg-amber-bg px-3 py-2.5 text-[12.5px] text-ink2"
            >
                <p>
                    {{
                        card.wording.state === 'waiting'
                            ? 'WhatsApp is checking your standard message. Until it is approved, reminders reach only people who wrote in the last 24 hours.'
                            : `WhatsApp has not approved your standard message, so reminders reach only people who wrote in the last 24 hours. ${card.wording.note ?? ''}`
                    }}
                </p>
                <button
                    v-if="card.wording.state !== 'waiting' && !disabled"
                    type="button"
                    class="btn btn-ghost btn-sm mt-2"
                    :disabled="busy"
                    @click="router.post(route('settings.integrations.wording'), {}, { preserveScroll: true, preserveState: true })"
                >
                    Send it for approval
                </button>
            </div>
            <p v-if="card.status === 'sandbox'" class="mt-3 rounded-xl bg-amber-bg px-3 py-2 text-[12.5px] text-ink2">
                {{ look.practice ?? 'You are practising. Everything works on screen, and nothing leaves TravelSetu.' }}
            </p>
            <p v-if="!card.live" class="hint mt-2">Testing only. Production is unavailable for this provider.</p>
            <p v-else-if="isOn" class="hint mt-2">To test instead, skip this connection first. Skipping removes its saved keys.</p>
            <slot />
            <footer class="mt-auto flex flex-wrap items-center gap-2 pt-4">
                <template v-if="!card.in_plan"
                    ><span class="hint flex-1">Not part of your plan.</span
                    ><Link :href="route('settings.show', 'plan')" class="btn btn-soft btn-sm">See plans</Link></template
                >
                <template v-else-if="disabled"><span class="hint">Ask someone with checker rights to change this.</span></template>
                <template v-else>
                    <button v-if="card.live && card.status !== 'connected'" type="button" class="btn btn-solid btn-sm" @click="open">
                        {{ card.status === 'error' ? 'Renew the keys' : 'Production' }}
                    </button>
                    <button
                        v-if="card.status === 'disconnected' && card.provider !== 'website_form'"
                        type="button"
                        class="btn btn-ghost btn-sm"
                        :disabled="busy"
                        @click="practise"
                    >
                        Testing
                    </button>
                    <button
                        v-if="isOn"
                        type="button"
                        class="btn btn-ghost btn-sm"
                        :disabled="busy"
                        @click="send('post', 'settings.integrations.check')"
                    >
                        Test
                    </button>
                    <button v-if="card.status === 'connected'" type="button" class="btn btn-ghost btn-sm" @click="open">Change keys</button>
                    <button v-if="card.status !== 'disconnected'" type="button" class="btn btn-plain btn-sm" :disabled="busy" @click="off">
                        Skip
                    </button>
                    <span v-if="isOn && card.checked_at" class="hint ml-auto">Checked {{ ago(card.checked_at) }}</span>
                </template>
            </footer>
        </template>
    </article>
</template>
