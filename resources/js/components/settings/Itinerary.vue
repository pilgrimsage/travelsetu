<script setup>
import { computed } from 'vue';
import SettingsCard from '@/components/settings/SettingsCard.vue';
import Field from '@/components/ui/Field.vue';
import TagInput from '@/components/ui/TagInput.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { useSection } from '@/lib/settings';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const { form, save, error } = useSection('itinerary', props.desk.values);
const modes = {
    personalised: ['Made for each traveller', 'Their name, dates, group, hotel and price are filled in before it goes out.', 'user-check'],
    plain: ['The same paper for everyone', 'Nothing is filled in. Quicker, but it reads like a leaflet.', 'file-text'],
};
const masters = {
    admins: ['Checkers only', "Others send copies and can't change the original.", 'lock'],
    anyone: ['Everyone who makes itineraries', 'Quicker, but one mistake reaches every traveller.', 'users'],
};
const isPlain = computed(() => form.values.mode === 'plain');
const reads = (key) => (isPlain.value || !form.values.fields[key] ? props.desk.fields[key].blank : props.desk.sample[key]);
const design = computed(() => props.desk.designs[form.values.default_design]);
</script>

<template>
    <div class="grid items-start gap-3 xl:grid-cols-[minmax(0,1fr)_340px]">
        <SettingsCard
            title="How new itineraries start"
            sub="You can still change each one before you send it."
            :form="form"
            :disabled="!checks"
            @save="save"
        >
            <Field label="What the traveller gets" :error="error('mode')"
                ><div class="grid gap-2 sm:grid-cols-2">
                    <button
                        v-for="([title, text, icon], key) in modes"
                        :key="key"
                        type="button"
                        class="flex items-start gap-3 rounded-2xl border p-3.5 text-left"
                        :class="form.values.mode === key ? 'border-g500 bg-g50' : 'border-line hover:bg-soft'"
                        :aria-pressed="form.values.mode === key"
                        @click="form.values.mode = key"
                    >
                        <Icon :name="icon" :size="18" class="mt-0.5 shrink-0 text-brand" /><span
                            ><b class="block text-[13px]">{{ title }}</b
                            ><span class="hint">{{ text }}</span></span
                        >
                    </button>
                </div></Field
            >
            <Field class="mt-5" label="Design" :error="error('default_design')"
                ><div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    <button
                        v-for="(d, key) in desk.designs"
                        :key="key"
                        type="button"
                        class="relative overflow-hidden rounded-xl text-left ring-1"
                        :class="form.values.default_design === key ? 'ring-2 ring-g500' : 'ring-line hover:ring-g300'"
                        :aria-pressed="form.values.default_design === key"
                        @click="form.values.default_design = key"
                    >
                        <span class="block h-9" :style="{ background: `linear-gradient(140deg, ${d.from}, ${d.to})` }" /><span
                            class="block px-2.5 py-1.5"
                            ><b class="block text-[12px]">{{ d.name }}</b
                            ><span class="block truncate text-[10.5px] text-ink3">{{ d.about }}</span></span
                        ><span
                            v-if="form.values.default_design === key"
                            class="absolute top-1.5 right-1.5 flex size-5 items-center justify-center rounded-full bg-white text-g700"
                            ><Icon name="check" :size="13"
                        /></span>
                    </button></div
            ></Field>
            <div class="mt-5 grid gap-x-8 gap-y-4 sm:grid-cols-2">
                <div>
                    <p class="label">Filled in from the lead</p>
                    <div class="divide-y divide-line" :class="isPlain && 'opacity-50'">
                        <Toggle
                            v-for="(field, key) in desk.fields"
                            :key="key"
                            class="py-2"
                            :model-value="!isPlain && form.values.fields[key]"
                            :label="field.label"
                            :disabled="isPlain || !checks"
                            @update:model-value="(on) => (form.values.fields = { ...form.values.fields, [key]: on })"
                        />
                    </div>
                </div>
                <div>
                    <p class="label">Sections</p>
                    <div class="divide-y divide-line">
                        <Toggle
                            v-for="(label, key) in desk.sections"
                            :key="key"
                            class="py-2"
                            :model-value="form.values.sections[key]"
                            :label="label"
                            :disabled="!checks"
                            @update:model-value="(on) => (form.values.sections = { ...form.values.sections, [key]: on })"
                        />
                    </div>
                </div>
            </div>
            <Field class="mt-5" label="Who may change the originals" :error="error('who_can_save_master')"
                ><div class="grid gap-2 sm:grid-cols-2">
                    <button
                        v-for="([title, text, icon], key) in masters"
                        :key="key"
                        type="button"
                        class="flex items-start gap-3 rounded-2xl border p-3.5 text-left"
                        :class="form.values.who_can_save_master === key ? 'border-g500 bg-g50' : 'border-line hover:bg-soft'"
                        :aria-pressed="form.values.who_can_save_master === key"
                        @click="form.values.who_can_save_master = key"
                    >
                        <Icon :name="icon" :size="18" class="mt-0.5 shrink-0 text-brand" /><span
                            ><b class="block text-[13px]">{{ title }}</b
                            ><span class="hint">{{ text }}</span></span
                        >
                    </button>
                </div></Field
            >
            <div class="mt-5 grid gap-4 sm:grid-cols-[180px_minmax(0,1fr)]">
                <Field v-slot="{ id }" label="A quote is valid for" :error="error('quote_valid_days')"
                    ><select :id="id" v-model.number="form.values.quote_valid_days" class="input">
                        <option v-for="d in [3, 5, 7, 10, 14, 30]" :key="d" :value="d">{{ d }} days</option>
                    </select></Field
                >
                <Field v-slot="{ id }" label="Categories" :error="error('categories')" hint="Used to sort your itineraries."
                    ><TagInput :id="id" v-model="form.values.categories" :max="20"
                /></Field>
                <Field v-slot="{ id }" label="Line at the bottom of every page" optional class="sm:col-span-2" :error="error('footer')"
                    ><input :id="id" v-model="form.values.footer" class="input" maxlength="300"
                /></Field>
            </div>
        </SettingsCard>
        <aside class="card overflow-hidden !p-0">
            <div class="px-5 py-6 text-white" :style="{ background: `linear-gradient(140deg, ${design.from}, ${design.to})` }">
                <p class="text-[11px] tracking-wide uppercase opacity-80">What they see</p>
                <p class="mt-1 font-serif text-[24px] leading-tight">Prepared for {{ reads('name') }}</p>
            </div>
            <dl class="flex flex-col gap-2 p-5 text-[13px]">
                <div v-for="(field, key) in desk.fields" v-show="key !== 'name'" :key="key" class="flex justify-between gap-3">
                    <dt class="text-ink3">{{ field.label }}</dt>
                    <dd class="text-right font-medium" :class="reads(key).startsWith('{{') && 'text-red'">{{ reads(key) }}</dd>
                </div>
            </dl>
            <p v-if="isPlain" class="mx-5 mb-5 rounded-xl bg-amber-bg px-3 py-2 text-[12.5px]">
                Travellers would see the words in double brackets as they are. Write your originals without them if you send plain papers.
            </p>
        </aside>
    </div>
</template>
