<script setup>
import Avatar from '@/components/ui/Avatar.vue';
import ChannelBadge from '@/components/ui/ChannelBadge.vue';
import { ago, dayKey, shortDate, time, today } from '@/lib/format';

defineProps({ chat: { type: Object, required: true }, active: Boolean });
defineEmits(['open']);
const when = (at) => (dayKey(at) === today() ? time(at) : shortDate(at));
</script>

<template>
    <button
        type="button"
        class="flex w-full items-start gap-3 border-b border-line px-4 py-3 text-left last:border-0 hover:bg-soft"
        :class="active && '!bg-g50'"
        :aria-current="active ? 'true' : undefined"
        @click="$emit('open', chat.id)"
    >
        <Avatar :name="chat.name ?? '?'" :size="40" />
        <span class="min-w-0 flex-1">
            <span class="flex items-center gap-1.5"
                ><span class="truncate text-[13.5px]" :class="chat.unread ? 'font-bold' : 'font-semibold'">{{ chat.name }}</span
                ><ChannelBadge :channel="chat.channel" icon-only class="!size-4.5 shrink-0 [&_svg]:size-3" /><Icon
                    v-if="chat.starred"
                    name="star"
                    :size="12"
                    class="shrink-0 text-amber"
                /><span class="hint ml-auto shrink-0" :title="ago(chat.at)">{{ when(chat.at) }}</span></span
            >
            <span class="mt-0.5 flex items-start gap-2"
                ><span class="line-clamp-1 flex-1 text-[12.5px]" :class="chat.unread ? 'font-medium text-ink' : 'text-ink3'"
                    ><span v-if="chat.kind === 'supplier'" class="badge tone-gray mr-1 !px-1.5 !py-0 !text-[9.5px]">Supplier</span
                    >{{ chat.preview }}</span
                ><span
                    v-if="chat.unread"
                    class="num flex h-5 min-w-5 shrink-0 items-center justify-center rounded-full bg-g500 px-1.5 text-[10.5px] font-bold text-white"
                    >{{ chat.unread }}</span
                ></span
            >
            <span v-if="chat.needs_human" class="mt-1 inline-flex items-center gap-1 text-[11px] font-medium text-red"
                ><Icon name="headset" :size="12" />Needs a person</span
            >
        </span>
    </button>
</template>
