<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Badge from '@/components/ui/Badge.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Toggle from '@/components/ui/Toggle.vue';
import PlatformLayout from '@/layouts/PlatformLayout.vue';
import { money, number, plural } from '@/lib/format';

defineOptions({ layout: PlatformLayout });
const props = defineProps({
    plans: { type: Array, required: true },
    features: { type: Object, required: true },
    limits: { type: Object, required: true },
});
const open = ref(false);
const editing = ref(null);
const lines = ref('');
const form = useForm({
    name: '',
    tagline: '',
    price_monthly: '',
    price_yearly: '',
    highlights: [],
    features: [],
    limits: {},
    is_public: true,
});
function edit(plan) {
    editing.value = plan;
    Object.assign(form, {
        name: plan?.name ?? '',
        tagline: plan?.tagline ?? '',
        price_monthly: plan?.price_monthly ?? '',
        price_yearly: plan?.price_yearly ?? '',
        features: [...(plan?.features ?? [])],
        limits: Object.fromEntries(Object.keys(props.limits).map((key) => [key, plan?.limits[key] ?? ''])),
        is_public: plan?.is_public ?? true,
    });
    lines.value = (plan?.highlights ?? []).join('\n');
    form.clearErrors();
    open.value = true;
}
function save() {
    form.transform((data) => ({
        ...data,
        highlights: lines.value
            .split('\n')
            .map((line) => line.trim())
            .filter(Boolean),
        limits: Object.fromEntries(Object.entries(data.limits).map(([key, value]) => [key, value === '' ? null : value])),
    }));
    const options = { preserveScroll: true, onSuccess: () => (open.value = false) };
    if (editing.value) form.patch(route('platform.plans.update', editing.value.id), options);
    else form.post(route('platform.plans.store'), options);
}
const flip = (key) =>
    (form.features = form.features.includes(key) ? form.features.filter((item) => item !== key) : [...form.features, key]);
</script>

<template>
    <Head title="Plans" />
    <PageHead title="Plans" sub="What agencies can buy, and what each plan opens."
        ><button type="button" class="btn btn-solid" @click="edit(null)"><Icon name="plus" :size="16" />New plan</button></PageHead
    >
    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
        <article v-for="plan in plans" :key="plan.id" class="card flex flex-col">
            <div class="flex items-start justify-between gap-2">
                <h2 class="text-[17px] font-semibold">{{ plan.name }}</h2>
                <Badge :tone="plan.is_public ? 'green' : 'gray'">{{ plan.is_public ? 'On sale' : 'Hidden' }}</Badge>
            </div>
            <p class="hint mt-0.5">{{ plan.tagline }}</p>
            <p class="mt-3 flex flex-wrap items-baseline gap-x-1.5">
                <b class="text-[22px] font-semibold">{{ money(plan.price_monthly, plan.currency) }}</b>
                <span class="hint">a month, {{ money(plan.price_yearly, plan.currency) }} a year</span>
            </p>
            <dl class="rows mt-3 text-[13px]">
                <div v-for="(label, key) in limits" :key="key" class="flex justify-between gap-3 py-1.5">
                    <dt class="text-ink3">{{ label }}</dt>
                    <dd class="num font-medium">{{ plan.limits[key] ? number(plan.limits[key]) : 'No limit' }}</dd>
                </div>
            </dl>
            <ul class="mt-3 flex flex-1 flex-col gap-1.5 text-[12.5px]">
                <li v-for="(label, key) in features" :key="key" class="flex gap-2" :class="!plan.features.includes(key) && 'text-mut'">
                    <Icon
                        :name="plan.features.includes(key) ? 'check' : 'minus'"
                        :size="14"
                        class="mt-0.5 shrink-0"
                        :class="plan.features.includes(key) && 'text-brand'"
                    />{{ label }}<span v-if="!plan.features.includes(key)" class="sr-only">(not included)</span>
                </li>
            </ul>
            <div class="mt-4 flex items-center justify-between border-t border-line pt-3">
                <span class="hint">{{ plural(plan.agencies_count, 'agency', 'agencies') }}</span><button
                    type="button"
                    class="btn btn-ghost btn-sm"
                    @click="edit(plan)"
                >
                    <Icon name="pencil" :size="15" />Change
                </button>
            </div>
        </article>
    </div>

    <Modal
        v-model:open="open"
        :title="editing ? `Change ${editing.name}` : 'New plan'"
        sub="Prices count from each agency's next bill. Features and limits count at once."
        width="720px"
    >
        <form id="plan-edit" class="flex flex-col gap-5" @submit.prevent="save">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field v-slot="{ id }" label="Name" :error="form.errors.name"
                    ><input :id="id" v-model="form.name" class="input" maxlength="60"
                /></Field>
                <Field v-slot="{ id }" label="Who it is for" optional :error="form.errors.tagline"
                    ><input :id="id" v-model="form.tagline" class="input" maxlength="160"
                /></Field>
                <Field v-slot="{ id }" label="Price a month" :error="form.errors.price_monthly"
                    ><input :id="id" v-model="form.price_monthly" type="number" min="0" step="1" class="input"
                /></Field>
                <Field v-slot="{ id }" label="Price a year" :error="form.errors.price_yearly"
                    ><input :id="id" v-model="form.price_yearly" type="number" min="0" step="1" class="input"
                /></Field>
            </div>
            <fieldset>
                <legend class="label">Limits</legend>
                <div class="grid gap-4 sm:grid-cols-3">
                    <Field v-for="(label, key) in limits" :key="key" v-slot="{ id }" :label="label" :error="form.errors[`limits.${key}`]"
                        ><input :id="id" v-model="form.limits[key]" type="number" min="1" class="input" placeholder="No limit"
                    /></Field>
                </div>
            </fieldset>
            <fieldset>
                <legend class="label">What it opens</legend>
                <div class="grid gap-x-5 gap-y-2 sm:grid-cols-2">
                    <label v-for="(label, key) in features" :key="key" class="flex cursor-pointer items-center gap-2.5 text-[13px]"
                        ><input type="checkbox" class="check" :checked="form.features.includes(key)" @change="flip(key)" />{{
                            label
                        }}</label
                    >
                </div>
            </fieldset>
            <Field
                v-slot="{ id }"
                label="What the price card says"
                hint="One line each, up to 10."
                :error="form.errors.highlights || Object.entries(form.errors).find(([key]) => key.startsWith('highlights.'))?.[1]"
            >
                <textarea :id="id" v-model="lines" class="input grows" rows="4" />
            </Field>
            <Toggle v-model="form.is_public" label="On sale" text="Agencies on a hidden plan keep it. New ones can't pick it." />
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="plan-edit" class="btn btn-solid" :disabled="form.processing">Save</button></template
        >
    </Modal>
</template>
