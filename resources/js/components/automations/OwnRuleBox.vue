<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, useId, watch } from 'vue';
import Modal from '@/components/ui/Modal.vue';
import { symbol } from '@/lib/format';

/** The box to make or change a rule: when all of this is true, do all of that. */
const props = defineProps({
    rule: { type: Object, default: null },
    may: { type: Object, required: true },
    options: { type: Object, required: true },
});
const open = defineModel('open', { type: Boolean, default: false });
const id = useId();
const MOST = 3;

const kinds = { lead: 'A lead', campaign: 'An ad campaign' };
const starts = {
    lead: { if: [{ is: 'says', words: '' }], then: [{ do: 'label', label: '' }] },
    campaign: {
        if: [{ is: 'no_bookings', amount: 10000, days: 14 }],
        then: [{ do: 'pause' }],
    },
};
/** What a person can fill in. The sentences in the options say which of these a part needs. */
const fields = {
    words: { label: 'Words, with commas between them', wide: true, placeholder: 'honeymoon, anniversary' },
    place: { label: 'Places, with commas between them', wide: true, placeholder: 'Bhutan, Sikkim' },
    text: { label: 'Message', wide: true, area: true, hint: '{name} and {place} are filled in for each person.' },
    label: { label: 'Label', placeholder: 'Honeymoon', list: 'labels' },
    campaign: { label: 'Campaign', from: 'campaigns' },
    channel: { label: 'Channel', from: 'channels' },
    person: { label: 'Person', from: 'people' },
    amount: { label: 'Amount', number: true, money: true },
    count: { label: 'How many', number: true },
    days: { label: 'Days', number: true, start: 7 },
    percent: { label: 'Percent', number: true, start: 20 },
};
const form = useForm({ about: 'lead', if: [], then: [] });
const copy = (value) => JSON.parse(JSON.stringify(value));
const begin = (about) => Object.assign(form, { about, ...copy(starts[about]) });

watch(
    open,
    (isOpen) => {
        if (!isOpen) return;
        form.clearErrors();
        if (props.rule)
            Object.assign(form, copy({ about: props.rule.config.about, if: props.rule.config.if, then: props.rule.config.then }));
        else begin(props.may.lead ? 'lead' : 'campaign');
    },
    { immediate: true },
);

const parts = computed(() => [
    {
        key: 'if',
        name: 'is',
        title: 'When it',
        add: 'Add a condition',
        all: props.options.when[form.about],
        hint: 'All of these have to be true.',
    },
    { key: 'then', name: 'do', title: 'Then', add: 'Add a step', all: props.options.then[form.about], hint: '' },
]);
const needs = (sentence) => [...(sentence ?? '').matchAll(/\{(\w+)\}/g)].map((found) => found[1]);
const asOption = (sentence) => sentence.replace(/\{\w+\}/g, '…');
const free = (part, row) =>
    Object.keys(part.all).filter((key) => key === row?.[part.name] || !form[part.key].some((other) => other[part.name] === key));
const blank = (part, key) => ({
    [part.name]: key,
    ...Object.fromEntries(needs(part.all[key]).map((field) => [field, fields[field].start ?? ''])),
});
const choose = (part, i, key) => {
    const was = form[part.key][i];
    const next = blank(part, key);
    // What was typed stays when the new sentence asks for the same thing.
    for (const field of Object.keys(next)) if (field !== part.name && was[field]) next[field] = was[field];
    form[part.key][i] = next;
    form.clearErrors();
};
const add = (part) => form[part.key].push(blank(part, free(part)[0]));
const drop = (part, i) => (form[part.key].splice(i, 1), form.clearErrors());
const people = computed(() => props.options.people.filter((person) => person[form.about]));
const choices = (field) => (field.from === 'people' ? people.value : props.options[field.from]);
const nameOf = (field, row) => (field === 'amount' && row.do === 'raise' ? 'Never above, a day' : fields[field].label);
const save = () =>
    form[props.rule ? 'patch' : 'post'](props.rule ? route('rules.update', props.rule.id) : route('rules.store'), {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
</script>

<template>
    <Modal v-model:open="open" :title="rule ? 'Change this rule' : 'A rule of your own'" width="600px">
        <form :id="`${id}-form`" class="flex flex-col gap-5" @submit.prevent="save">
            <div v-if="!rule && may.lead && may.campaign">
                <p class="label">This rule is about</p>
                <div class="seg">
                    <button
                        v-for="(name, key) in kinds"
                        :key="key"
                        type="button"
                        :class="{ on: form.about === key }"
                        :aria-pressed="form.about === key"
                        @click="begin(key)"
                    >
                        {{ name }}
                    </button>
                </div>
            </div>
            <fieldset v-for="part in parts" :key="part.key" class="min-w-0">
                <legend class="h3">{{ part.key === 'if' ? `When ${kinds[form.about].toLowerCase()}` : part.title }}</legend>
                <p v-if="part.hint && form[part.key].length > 1" class="hint">{{ part.hint }}</p>
                <div v-for="(row, i) in form[part.key]" :key="i" class="panel mt-2">
                    <div class="flex items-center gap-2">
                        <select
                            :value="row[part.name]"
                            class="input"
                            :aria-label="`${part.key === 'if' ? 'Condition' : 'Step'} ${i + 1}`"
                            @change="choose(part, i, $event.target.value)"
                        >
                            <option v-for="key in free(part, row)" :key="key" :value="key">{{ asOption(part.all[key]) }}</option></select
                        ><button
                            v-if="form[part.key].length > 1"
                            type="button"
                            class="btn btn-plain btn-icon"
                            :aria-label="`Remove ${part.key === 'if' ? 'condition' : 'step'} ${i + 1}`"
                            @click="drop(part, i)"
                        >
                            <Icon name="x" :size="15" />
                        </button>
                    </div>
                    <p v-if="form.errors[`${part.key}.${i}.${part.name}`]" class="error" role="alert">
                        {{ form.errors[`${part.key}.${i}.${part.name}`] }}
                    </p>
                    <div v-if="needs(part.all[row[part.name]]).length" class="mt-2.5 flex flex-wrap gap-2.5">
                        <div
                            v-for="field in needs(part.all[row[part.name]])"
                            :key="field"
                            :class="fields[field].wide ? 'w-full' : 'min-w-[140px] flex-1'"
                        >
                            <label :for="`${id}-${part.key}-${i}-${field}`" class="label"
                                >{{ nameOf(field, row) }}{{ fields[field].money ? ` (${symbol()})` : '' }}</label
                            ><textarea
                                v-if="fields[field].area"
                                :id="`${id}-${part.key}-${i}-${field}`"
                                v-model="row[field]"
                                class="input"
                                rows="3"
                                maxlength="600"
                            /><select
                                v-else-if="fields[field].from"
                                :id="`${id}-${part.key}-${i}-${field}`"
                                v-model="row[field]"
                                class="input"
                            >
                                <option value="" disabled>Choose</option>
                                <option v-for="choice in choices(fields[field])" :key="choice.id" :value="choice.id">
                                    {{ choice.name }}
                                </option></select
                            ><input
                                v-else-if="fields[field].number"
                                :id="`${id}-${part.key}-${i}-${field}`"
                                v-model.number="row[field]"
                                type="number"
                                inputmode="decimal"
                                min="1"
                                step="any"
                                class="input"
                            /><input
                                v-else
                                :id="`${id}-${part.key}-${i}-${field}`"
                                v-model="row[field]"
                                class="input"
                                :placeholder="fields[field].placeholder"
                                :list="fields[field].list ? `${id}-${fields[field].list}` : null"
                                :maxlength="field === 'label' ? 30 : 200"
                            />
                            <p v-if="form.errors[`${part.key}.${i}.${field}`]" class="error" role="alert">
                                {{ form.errors[`${part.key}.${i}.${field}`] }}
                            </p>
                            <p v-else-if="fields[field].hint" class="hint mt-1">{{ fields[field].hint }}</p>
                        </div>
                    </div>
                </div>
                <p v-if="form.errors[part.key]" class="error" role="alert">{{ form.errors[part.key] }}</p>
                <button
                    v-if="form[part.key].length < MOST && free(part).length"
                    type="button"
                    class="link mt-2 text-[12.5px]"
                    @click="add(part)"
                >
                    {{ part.add }}
                </button>
            </fieldset>
            <datalist :id="`${id}-labels`"><option v-for="label in options.labels" :key="label" :value="label" /></datalist>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button type="submit" :form="`${id}-form`" class="btn btn-cta" :disabled="form.processing">
                {{ rule ? 'Save' : 'Switch it on' }}
            </button></template
        >
    </Modal>
</template>
