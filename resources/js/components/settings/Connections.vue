<script setup>
import { Link } from '@inertiajs/vue3';
import ConnectionCard from '@/components/settings/ConnectionCard.vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import Badge from '@/components/ui/Badge.vue';
import Field from '@/components/ui/Field.vue';
import { useSection } from '@/lib/settings';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const { form, save, error } = useSection('email', { signature: props.desk.signature });
</script>

<template>
    <div class="grid gap-3 lg:grid-cols-2">
        <ConnectionCard v-for="card in desk.cards" :key="card.id" :card="card" :disabled="!checks" />
        <article v-if="desk.ai" class="card flex flex-col">
            <header class="flex items-start gap-3">
                <span class="tone-purple flex size-10 shrink-0 items-center justify-center rounded-xl"
                    ><Icon name="sparkles" :size="20"
                /></span>
                <div class="min-w-0 flex-1">
                    <h3 class="h3">AI</h3>
                    <p class="hint mt-0.5">Writes replies, summaries and ad text.</p>
                </div>
                <Badge v-if="!desk.ai.enabled" tone="gray">Skipped</Badge
                ><Badge v-else-if="desk.ai.error" tone="red" icon="alert-triangle">Needs attention</Badge
                ><Badge v-else-if="desk.ai.has_key" tone="green" icon="check">Production</Badge
                ><Badge v-else tone="amber" icon="flag">Testing</Badge>
            </header>
            <p v-if="!desk.ai.enabled" class="hint mt-3">AI replies and drafts are switched off.</p>
            <p v-else-if="desk.ai.error" class="mt-3 rounded-xl bg-red-bg px-3 py-2 text-[12.5px] text-red" role="alert">
                {{ desk.ai.error }}
            </p>
            <p v-else-if="desk.ai.has_key" class="mt-4 text-[13px] text-ink2">
                Replies are written by <b>{{ desk.ai.vendor_name }}</b>, model {{ desk.ai.model }}.
            </p>
            <p v-else class="mt-3 rounded-xl bg-amber-bg px-3 py-2 text-[12.5px] text-ink2">
                Without a key, simple built-in answers are used. Bring your own key for real AI replies.
            </p>
            <footer class="mt-auto pt-4">
                <Link :href="route('settings.show', 'ai')" class="btn btn-ghost btn-sm">Choose mode</Link>
            </footer>
        </article>
        <SettingsCard
            class="lg:col-span-2"
            title="Email signature"
            sub="Added below every email to a traveller."
            :form="form"
            :disabled="!checks"
            @save="save"
        >
            <Field v-slot="{ id }" :error="error('signature')">
                <textarea
                    :id="id"
                    v-model="form.values.signature"
                    class="input"
                    rows="3"
                    maxlength="600"
                    aria-label="Email signature"
                    placeholder="Your name, your agency, your phone number"
                />
            </Field>
        </SettingsCard>
    </div>
    <p class="hint mt-4 flex items-start gap-1.5">
        <Icon name="lock" :size="14" class="mt-0.5" />Keys are stored encrypted and are never shown again. Each morning TravelSetu checks
        that they still work and tells you when one has stopped.
    </p>
</template>
