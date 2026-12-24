<script setup>
import { router, useForm } from '@inertiajs/vue3';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import Field from '@/components/ui/Field.vue';
import FileButton from '@/components/ui/FileButton.vue';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const form = useForm({
    part: 'address',
    ...Object.fromEntries(Object.entries(props.desk.business).map(([key, value]) => [key, value ?? ''])),
});
const save = () => form.patch(route('account.business'), { preserveScroll: true, onSuccess: () => form.defaults() });
const logo = (file) =>
    router.post(route('account.logo'), { logo: file }, { preserveScroll: true, preserveState: true, forceFormData: true });
const noLogo = () => router.delete(route('account.logo.destroy'), { preserveScroll: true, preserveState: true });
</script>

<template>
    <div class="grid items-start gap-3 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <SettingsCard
            title="Business details"
            sub="Shown on quotes, invoices and every page a traveller opens."
            :form="form"
            :disabled="!checks"
            @save="save"
        >
            <div class="grid gap-4 sm:grid-cols-2">
                <Field v-slot="{ id }" label="Business name" class="sm:col-span-2" :error="form.errors.name"
                    ><input :id="id" v-model="form.name" class="input" maxlength="120"
                /></Field>
                <Field v-slot="{ id }" label="Website" optional :error="form.errors.website"
                    ><input :id="id" v-model="form.website" type="url" class="input" placeholder="https://" maxlength="200"
                /></Field>
                <Field v-slot="{ id }" label="Email for travellers" optional :error="form.errors.support_email"
                    ><input :id="id" v-model="form.support_email" type="email" class="input" maxlength="255"
                /></Field>
                <Field v-slot="{ id }" label="Phone for travellers" optional :error="form.errors.support_phone"
                    ><input :id="id" v-model="form.support_phone" type="tel" class="input" maxlength="30"
                /></Field>
                <Field v-slot="{ id }" label="Address" optional :error="form.errors.address_line"
                    ><input :id="id" v-model="form.address_line" class="input" maxlength="200" placeholder="Building, street"
                /></Field>
                <Field v-slot="{ id }" label="City" optional :error="form.errors.city"
                    ><input :id="id" v-model="form.city" class="input" maxlength="80"
                /></Field>
                <Field v-slot="{ id }" label="State" optional hint="GST is split by state, so keep this right." :error="form.errors.state"
                    ><input :id="id" v-model="form.state" class="input" maxlength="80"
                /></Field>
                <Field v-slot="{ id }" label="PIN code" optional :error="form.errors.postal_code"
                    ><input :id="id" v-model="form.postal_code" class="input" maxlength="12"
                /></Field>
                <Field v-slot="{ id }" label="Country" :error="form.errors.country"
                    ><select :id="id" v-model="form.country" class="input">
                        <option v-for="(name, code) in desk.countries" :key="code" :value="code">{{ name }}</option>
                    </select></Field
                >
                <Field
                    v-slot="{ id }"
                    label="Time zone"
                    class="sm:col-span-2"
                    hint="All times and daily reminders follow it."
                    :error="form.errors.timezone"
                    ><select :id="id" v-model="form.timezone" class="input">
                        <option v-for="zone in desk.timezones" :key="zone" :value="zone">{{ zone.replaceAll('_', ' ') }}</option>
                    </select></Field
                >
            </div>
        </SettingsCard>
        <section class="card">
            <h2 class="h3">Logo</h2>
            <p class="sub mt-0.5">On invoices, itineraries, your booking page and your digital card.</p>
            <div class="mt-4 flex h-40 items-center justify-center rounded-2xl border border-dashed border-line bg-soft p-5">
                <img
                    v-if="desk.logo"
                    :src="desk.logo"
                    :alt="`Logo of ${desk.business.name}`"
                    class="max-h-full max-w-full object-contain"
                /><span v-else class="font-serif text-[26px] text-ink3">{{ desk.business.name }}</span>
            </div>
            <div v-if="checks" class="mt-3 flex gap-2">
                <FileButton accept="image/jpeg,image/png,image/webp" :max-mb="4" class="btn btn-ghost btn-sm" @pick="logo"
                    ><Icon name="upload" :size="15" />{{ desk.logo ? 'Replace' : 'Upload a logo' }}</FileButton
                ><button v-if="desk.logo" type="button" class="btn btn-plain btn-sm" @click="noLogo">Remove</button>
            </div>
            <p class="hint mt-3">A PNG with a clear background looks best. Up to 4 MB.</p>
        </section>
    </div>
</template>
