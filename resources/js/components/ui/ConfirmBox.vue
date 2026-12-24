<script setup>
import { computed } from 'vue';
import Modal from './Modal.vue';
import { answer, question } from '@/lib/confirm';

const open = computed({ get: () => question.open, set: (value) => !value && answer(false) });
</script>

<template>
    <Modal v-model:open="open" :title="question.title" width="430px">
        <p class="text-[13.5px] text-ink2">{{ question.text }}</p>
        <template #foot>
            <button type="button" class="btn btn-ghost" @click="answer(false)">Cancel</button>
            <button type="button" class="btn" :class="question.danger ? 'btn-danger' : 'btn-cta'" @click="answer(true)">
                {{ question.action }}
            </button>
        </template>
    </Modal>
</template>
