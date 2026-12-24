<script setup>
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Field from '@/components/ui/Field.vue';
import QrCode from '@/components/ui/QrCode.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { embedCode } from '@/lib/embed';
import { useSection } from '@/lib/settings';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const { form, save, error } = useSection('leads', props.desk.leads);
const isOn = computed(() => ['connected', 'sandbox'].includes(props.desk.form.status));
const helping = ref(false);
const example = JSON.stringify(
    {
        name: 'Asha Sen',
        phone: '+91 55500 12345',
        destination: 'Bhutan',
        travel_date: '2027-04-20',
        adults: 2,
        source: 'Name of your campaign',
    },
    null,
    2,
);
const embed = computed(() => embedCode(props.desk.link, 'Enquiry form'));
const flip = (on) =>
    router.visit(route(on ? 'settings.integrations.connect' : 'settings.integrations.disconnect', props.desk.form.id), {
        method: on ? 'post' : 'delete',
        data: on ? { practise: true } : {},
        preserveScroll: true,
        preserveState: true,
    });
const sample = computed(() => (form.values.opening_message ?? '').replaceAll('{name}', 'Priya').replaceAll('{package}', 'Bhutan 5N/6D'));
const put = (word) =>
    (form.values.opening_message = `${form.values.opening_message ?? ''}${form.values.opening_message?.endsWith(' ') ? '' : ' '}{${word}}`);
</script>

<template>
    <div class="grid items-start gap-3 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
        <SettingsCard
            title="Where new leads go"
            sub="For people who fill in your form or come from an ad."
            :form="form"
            :disabled="!checks"
            @save="save"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <Field v-slot="{ id }" label="Who gets them" :error="error('routing')"
                    ><select :id="id" v-model="form.values.routing" class="input">
                        <option value="round_robin">Everyone in turn</option>
                        <option value="last_replied">Whoever answered last</option>
                        <option value="person">Always the same person</option>
                    </select></Field
                >
                <Field v-if="form.values.routing === 'person'" v-slot="{ id }" label="Person" :error="error('routing_user_id')"
                    ><select :id="id" v-model="form.values.routing_user_id" class="input">
                        <option :value="null">Pick someone</option>
                        <option v-for="person in desk.team" :key="person.id" :value="person.id">{{ person.name }}</option>
                    </select></Field
                >
                <Field v-slot="{ id }" label="First message goes out" :error="error('reply_within_seconds')"
                    ><select :id="id" v-model="form.values.reply_within_seconds" class="input">
                        <option :value="30">After 30 seconds</option>
                        <option :value="120">After 2 minutes</option>
                        <option :value="300">After 5 minutes</option>
                        <option :value="900">After 15 minutes</option>
                        <option :value="null">Never, a person writes first</option>
                    </select></Field
                >
                <Field v-slot="{ id }" label="Call it a high value lead from" :error="error('high_value_amount')"
                    ><input :id="id" v-model.number="form.values.high_value_amount" type="number" min="1" class="input"
                /></Field>
                <Field
                    v-slot="{ id }"
                    label="Link to your privacy page"
                    optional
                    class="sm:col-span-2"
                    :error="error('privacy_url')"
                    hint="An ad with a form inside needs it. The page says what you do with people's names and numbers."
                    ><input :id="id" v-model="form.values.privacy_url" type="url" class="input" maxlength="300" placeholder="https://"
                /></Field>
                <Field v-slot="{ id }" label="First message" class="sm:col-span-2" :error="error('opening_message')">
                    <textarea :id="id" v-model="form.values.opening_message" class="input" rows="4" maxlength="600" />
                </Field>
            </div>
            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                <span class="hint">Put in:</span
                ><button
                    v-for="(label, word) in { name: 'their first name', package: 'the trip they asked for' }"
                    :key="word"
                    type="button"
                    class="chip"
                    @click="put(word)"
                >
                    {{ label }}
                </button>
            </div>
            <p class="mt-3 rounded-2xl rounded-bl-md bg-g50 px-3.5 py-2.5 text-[13px]">
                <span class="hint mb-0.5 block">What Priya reads</span>{{ sample }}
            </p>
        </SettingsCard>

        <div class="flex flex-col gap-3">
            <section class="card">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="h3">Your enquiry form</h2>
                        <p class="sub mt-0.5">Every answer becomes a lead at once. Use the link in ads, on your website or in your bio.</p>
                    </div>
                    <Toggle bare :model-value="isOn" label="Enquiry form" :disabled="!checks" @update:model-value="flip" />
                </div>
                <template v-if="isOn">
                    <div class="mt-4 flex items-center gap-4">
                        <QrCode
                            :svg="desk.qr"
                            label="QR code of the enquiry form"
                            class="size-24 shrink-0 overflow-hidden rounded-xl bg-white p-1.5 ring-1 ring-line [&>svg]:size-full"
                        />
                        <div class="min-w-0 flex-1">
                            <a :href="desk.link" target="_blank" rel="noopener" class="link block truncate text-[12.5px]">{{
                                desk.link
                            }}</a>
                            <div class="mt-2 flex flex-wrap gap-2">
                                <CopyButton :text="desk.link" class="btn btn-soft btn-sm" label="Copy link" /><CopyButton
                                    :text="embed"
                                    class="btn btn-ghost btn-sm"
                                    label="Copy code for your website"
                                />
                            </div>
                        </div>
                    </div>
                    <p class="hint mt-3 border-t border-line pt-3">
                        Each campaign has its own link, so you can see which ad a lead came from. You find it on the campaign's page.
                    </p>
                </template>
                <p v-else class="mt-3 rounded-xl bg-soft px-3 py-2 text-[12.5px] text-ink2">
                    The form is closed. People who open the link see a short note and your phone number.
                </p>
            </section>
            <section v-if="isOn" class="card">
                <h2 class="h3">An address for other services</h2>
                <p class="sub mt-0.5">
                    A listing site, TikTok, LinkedIn or your own website can send leads here, directly or through a tool such as Zapier or
                    Make.
                </p>
                <div class="mt-3 flex items-center gap-2 rounded-xl bg-soft px-3 py-2">
                    <code class="min-w-0 flex-1 truncate text-[11.5px]">{{ desk.address }}</code><CopyButton
                        :text="desk.address"
                        class="btn btn-ghost btn-sm"
                    />
                </div>
                <button type="button" class="link mt-2 text-[12.5px]" :aria-expanded="helping" @click="helping = !helping">
                    What do I send?
                </button>
                <div v-if="helping" class="mt-2 text-[12.5px] text-ink2">
                    <p>
                        A POST request with a phone number or an email, and whatever else you know. Name the campaign as source, and the
                        lead is counted for it. Everything TravelSetu has no field for goes into the notes.
                    </p>
                    <pre class="mt-2 overflow-x-auto rounded-xl bg-soft px-3 py-2.5 text-[11.5px]">{{ example }}</pre>
                </div>
                <p class="hint mt-2">Keep it to yourself. Whoever has this address can add leads.</p>
            </section>
            <section class="card">
                <h2 class="h3">People who find you on Google Maps</h2>
                <p class="sub mt-0.5">
                    Google has no chat of its own any more. In your Google Business Profile, open Edit profile, Contact, Chat, and add
                    WhatsApp with the link https://wa.me/ and your number. Those chats arrive in your inbox here. You can also add your
                    enquiry form as the booking link.
                </p>
                <a
                    href="https://support.google.com/business/answer/15013580"
                    target="_blank"
                    rel="noopener"
                    class="link mt-2 inline-block text-[12.5px]"
                    >Google's guide<Icon name="external-link" :size="13" class="ml-1 inline"
                /></a>
            </section>
        </div>
    </div>
</template>
