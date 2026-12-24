<script setup>
import Field from '@/components/ui/Field.vue';

/** Typing your full name and ticking the box counts as a signature on every page for travellers. */
defineProps({ errors: { type: Object, default: () => ({}) }, label: { type: String, default: 'Your full name' } });
const name = defineModel('name', { type: String, default: '' });
const agree = defineModel('agree', { type: Boolean, default: false });
</script>

<template>
    <div class="flex flex-col gap-4">
        <Field v-slot="{ id, invalid }" :label="label" :error="errors.name"
            ><input :id="id" v-model="name" class="input" maxlength="120" autocomplete="name" :aria-invalid="invalid"
        /></Field>
        <div>
            <label class="flex items-start gap-2.5 text-[14px]"
                ><input v-model="agree" type="checkbox" class="check mt-0.5 !size-5" /><span><slot /></span
            ></label>
            <p v-if="errors.agree" class="error" role="alert">{{ errors.agree }}</p>
        </div>
    </div>
</template>
