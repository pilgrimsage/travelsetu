<script setup>
import Toggle from '@/components/ui/Toggle.vue';

/** Design, sections and fill-in fields. Used by the lead's copy, the master and Settings. */
defineProps({ desk: { type: Object, required: true }, disabled: Boolean, withFields: Boolean });
const options = defineModel('options', { type: Object, required: true });
const flip = (group, key, value) => (options.value[group] = { ...options.value[group], [key]: value });
</script>

<template>
    <section class="card">
        <h2 class="h3 mb-3">Design</h2>
        <div class="grid grid-cols-2 gap-2">
            <button
                v-for="(d, key) in desk.designs"
                :key="key"
                type="button"
                class="relative overflow-hidden rounded-xl text-left ring-1 disabled:opacity-60"
                :class="options.design === key ? 'ring-2 ring-g500' : 'ring-line hover:ring-g300'"
                :disabled="disabled"
                :aria-pressed="options.design === key"
                :title="d.about"
                @click="options.design = key"
            >
                <span class="block h-9" :style="{ background: `linear-gradient(140deg, ${d.from}, ${d.to})` }" /><span
                    class="block px-2.5 py-1.5"
                    ><b class="block text-[12px]">{{ d.name }}</b
                    ><span class="block truncate text-[10.5px] text-ink3">{{ d.about }}</span></span
                ><span
                    v-if="options.design === key"
                    class="absolute top-1.5 right-1.5 flex size-5 items-center justify-center rounded-full bg-white text-g700"
                    ><Icon name="check" :size="13"
                /></span>
            </button>
        </div>
    </section>
    <section class="card">
        <h2 class="h3 mb-1">Sections</h2>
        <div class="flex flex-col divide-y divide-line">
            <Toggle
                v-for="(label, key) in desk.sections"
                :key="key"
                class="py-2"
                :model-value="options.sections?.[key] ?? true"
                :label="label"
                :disabled="disabled"
                @update:model-value="(v) => flip('sections', key, v)"
            />
        </div>
        <template v-if="withFields"
            ><h3 class="h3 mt-4 mb-1">Filled in from the lead</h3>
            <div class="flex flex-col divide-y divide-line">
                <Toggle
                    v-for="(field, key) in desk.fields"
                    :key="key"
                    class="py-2"
                    :model-value="options.fields?.[key] ?? true"
                    :label="field.label"
                    :disabled="disabled"
                    @update:model-value="(v) => flip('fields', key, v)"
                /></div
        ></template>
        <h3 class="h3 mt-4 mb-1">In the PDF</h3>
        <div class="flex flex-col divide-y divide-line">
            <Toggle
                class="py-2"
                :model-value="options.footer_every_page ?? true"
                label="Footer on every page"
                :disabled="disabled"
                @update:model-value="(v) => (options.footer_every_page = v)"
            /><Toggle
                class="py-2"
                :model-value="options.page_numbers ?? true"
                label="Page numbers"
                :disabled="disabled"
                @update:model-value="(v) => (options.page_numbers = v)"
            />
        </div>
    </section>
</template>
