<script setup>
import { useUnsaved } from '@/lib/unsaved';

/** One settings form in a card, with its own Save button. */
const props = defineProps({
    title: { type: String, required: true },
    sub: { type: String, default: '' },
    form: { type: Object, required: true },
    disabled: Boolean,
});
defineEmits(['save']);
useUnsaved(() => props.form.isDirty && !props.form.processing);
</script>

<template>
    <form class="card" novalidate @submit.prevent="$emit('save')">
        <div class="mb-4">
            <h2 class="h3">{{ title }}</h2>
            <p v-if="sub" class="sub mt-0.5">{{ sub }}</p>
        </div>
        <fieldset :disabled="disabled"><slot /></fieldset>
        <div v-if="!disabled" class="mt-5 flex items-center gap-2 border-t border-line pt-4">
            <button class="btn btn-solid btn-sm" :disabled="!form.isDirty || form.processing">Save</button>
            <button v-if="form.isDirty" type="button" class="btn btn-ghost btn-sm" @click="(form.reset(), form.clearErrors())">Undo</button>
            <span v-if="form.isDirty" class="hint">Not saved yet</span>
        </div>
    </form>
</template>
