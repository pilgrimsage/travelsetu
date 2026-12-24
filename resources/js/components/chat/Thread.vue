<script setup>
import { computed, nextTick, ref, watch } from 'vue';
import Bubble from './Bubble.vue';
import { dayKey, longDate, today } from '@/lib/format';

/** Messages grouped by day. Stays at the newest one unless someone scrolled up. */
const props = defineProps({
    messages: { type: Array, required: true },
    name: { type: String, default: '' },
    channels: { type: Object, default: null },
    keeps: Boolean,
});
const emit = defineEmits(['keep']);
const box = ref(null);
const days = computed(() => {
    const groups = [];
    props.messages
        .filter((message) => message.status !== 'draft')
        .forEach((message) => {
            const day = dayKey(message.at);
            if (groups.at(-1)?.day !== day) groups.push({ day, items: [] });
            groups.at(-1).items.push(message);
        });

    return groups;
});
let isAtEnd = true;
const onScroll = ({ target: el }) => (isAtEnd = el.scrollHeight - el.scrollTop - el.clientHeight < 160);
const toEnd = () => box.value && (box.value.scrollTop = box.value.scrollHeight);
watch(
    () => props.messages.at(-1)?.id,
    async (now, before) => {
        const mayMove = isAtEnd || before === undefined || props.messages.at(-1)?.direction === 'out';
        await nextTick();
        if (mayMove) toEnd();
    },
    { immediate: true },
);
defineExpose({ toEnd });
</script>

<template>
    <!-- A photo gets its height when it has loaded, so then the end has moved. -->
    <div
        ref="box"
        class="scroll-thin flex flex-col gap-3 overflow-y-auto"
        role="log"
        aria-label="Messages"
        @scroll.passive="onScroll"
        @load.capture="isAtEnd && toEnd()"
    >
        <slot name="top" />
        <template v-for="group in days" :key="group.day">
            <p class="mx-auto rounded-full bg-card px-3 py-1 text-[11px] font-medium text-ink3 shadow-sm">
                {{ group.day === today() ? 'Today' : longDate(group.day) }}
            </p>
            <Bubble
                v-for="message in group.items"
                :key="message.id"
                :message="message"
                :name="name"
                :channel="channels?.[message.conversation_id]"
                :keeps="keeps"
                @keep="emit('keep', $event)"
            />
        </template>
        <slot />
    </div>
</template>
