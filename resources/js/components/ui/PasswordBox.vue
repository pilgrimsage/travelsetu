<script setup>
import { computed, ref, watch } from 'vue';
import Field from './Field.vue';
import Modal from './Modal.vue';
import { close, gate, tryPassword } from '@/lib/password';

const password = ref('');
const open = computed({ get: () => gate.open, set: (value) => !value && close(false) });
watch(open, () => (password.value = ''));
</script>

<template>
    <Modal v-model:open="open" title="Is it really you?" sub="Type your password to go on. We ask again after a few hours." width="430px">
        <form id="password-gate" @submit.prevent="password && tryPassword(password)">
            <Field v-slot="{ id }" label="Your password" :error="gate.error"
                ><input :id="id" v-model="password" type="password" class="input" autocomplete="current-password"
            /></Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="close(false)">Cancel</button
            ><button form="password-gate" class="btn btn-solid" :disabled="gate.busy || !password">Go on</button></template
        >
    </Modal>
</template>
