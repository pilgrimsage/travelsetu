<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import Toggle from '@/components/ui/Toggle.vue';

/** How vouchers and invoices look. Papers that are already out keep their old look. */
const props = defineProps({
    looks: { type: Object, required: true },
    kinds: { type: Object, required: true },
    now: { type: Object, required: true },
});
const open = defineModel('open', { type: Boolean, default: false });
const form = useForm({ look: 'classic', accent: '#0F5140', show_logo: true, signature: '', footer: '' });
const accents = ['#0F5140', '#1F4E9E', '#8A3B12', '#6B3FA0', '#B02A5B', '#22272B'];
watch(open, (isOpen) => isOpen && (form.clearErrors(), Object.assign(form, props.now)));
const preview = computed(() => (kind) => route('payments.style.preview', { ...form.data(), show_logo: form.show_logo ? 1 : 0, kind }));
const save = () => form.patch(route('payments.style'), { preserveScroll: true, onSuccess: () => (open.value = false) });
</script>

<template>
    <Modal v-model:open="open" side title="How your papers look" sub="Vouchers, proformas and tax invoices" width="500px">
        <form id="style-form" class="flex flex-col gap-5" @submit.prevent="save">
            <Field label="Look" :error="form.errors.look">
                <div class="grid grid-cols-2 gap-2.5">
                    <button
                        v-for="(label, key) in looks"
                        :key="key"
                        type="button"
                        class="rounded-2xl border p-3 text-left transition"
                        :class="form.look === key ? 'border-g500 bg-g50 ring-1 ring-g500' : 'border-line hover:border-g300'"
                        :aria-pressed="form.look === key"
                        @click="form.look = key"
                    >
                        <span class="mb-2.5 block h-24 overflow-hidden rounded-lg border border-line bg-white p-2.5" aria-hidden="true">
                            <span
                                class="block"
                                :class="
                                    {
                                        classic: 'border-b-2 pb-1.5',
                                        minimal: 'pb-1.5',
                                        duotone: '-m-2.5 mb-2 p-2.5',
                                        bold: '-m-2.5 mb-2 p-2.5',
                                    }[key]
                                "
                                :style="{
                                    borderColor: form.accent,
                                    background: key === 'bold' ? form.accent : key === 'duotone' ? `${form.accent}22` : 'transparent',
                                }"
                            >
                                <span class="block h-1.5 w-10 rounded" :style="{ background: key === 'bold' ? '#fff' : form.accent }" />
                            </span>
                            <span v-for="n in 3" :key="n" class="mt-1.5 flex justify-between gap-2"
                                ><span class="block h-1 flex-1 rounded bg-neutral-200" /><span class="block h-1 w-6 rounded bg-neutral-300"
                            /></span>
                            <span class="mt-2 ml-auto block h-1.5 w-9 rounded" :style="{ background: form.accent }" />
                        </span>
                        <b class="text-[13px] font-semibold">{{ label }}</b>
                    </button>
                </div>
            </Field>
            <Field label="Colour" :error="form.errors.accent">
                <div class="flex flex-wrap items-center gap-2">
                    <button
                        v-for="hex in accents"
                        :key="hex"
                        type="button"
                        class="size-8 rounded-full border-2 border-card ring-1 ring-line"
                        :class="form.accent.toLowerCase() === hex.toLowerCase() && '!ring-2 !ring-g500'"
                        :style="{ background: hex }"
                        :aria-label="`Colour ${hex}`"
                        :aria-pressed="form.accent === hex"
                        @click="form.accent = hex"
                    />
                    <label class="chip cursor-pointer"
                        >Other<input
                            v-model="form.accent"
                            type="color"
                            class="size-5 cursor-pointer border-0 bg-transparent p-0"
                            aria-label="Pick another colour"
                    /></label>
                </div>
            </Field>
            <Toggle v-model="form.show_logo" label="Show our logo" text="Add the logo under Account, Business." />
            <Field v-slot="{ id }" label="Signed by" optional hint="Printed above the footer." :error="form.errors.signature"
                ><input :id="id" v-model="form.signature" class="input" maxlength="80"
            /></Field>
            <Field v-slot="{ id }" label="Footer line" optional :error="form.errors.footer"
                ><input :id="id" v-model="form.footer" class="input" maxlength="160"
            /></Field>
            <div>
                <p class="label">See it on a real paper</p>
                <div class="flex flex-wrap gap-2">
                    <a
                        v-for="(label, key) in kinds"
                        :key="key"
                        :href="preview(key)"
                        target="_blank"
                        rel="noopener"
                        class="btn btn-ghost btn-sm"
                        ><Icon name="eye" :size="14" />{{ label }}</a
                    >
                </div>
            </div>
        </form>
        <template #foot>
            <button type="button" class="btn btn-ghost" @click="open = false">Cancel</button>
            <button form="style-form" class="btn btn-cta" :disabled="form.processing">Save</button>
        </template>
    </Modal>
</template>
