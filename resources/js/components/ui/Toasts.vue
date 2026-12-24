<script setup>
import { dismiss, notices } from '@/lib/notice';
</script>

<template>
    <div class="pointer-events-none fixed inset-x-0 bottom-20 z-[80] flex flex-col items-center gap-2 px-4" aria-live="polite">
        <TransitionGroup name="pop">
            <div
                v-for="item in notices"
                :key="item.id"
                class="pointer-events-auto flex max-w-lg items-center gap-2.5 rounded-2xl px-4 py-2.5 text-[13px] font-medium text-white shadow-lg"
                :class="item.tone === 'error' ? 'bg-[#8f2721]' : 'bg-g900'"
                :role="item.tone === 'error' ? 'alert' : 'status'"
            >
                <Icon :name="item.tone === 'error' ? 'alert-circle' : 'check'" :size="16" />
                <span>{{ item.text }}</span>
                <button type="button" aria-label="Dismiss" class="-mr-1 opacity-70 hover:opacity-100" @click="dismiss(item.id)">
                    <Icon name="x" :size="14" />
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>
