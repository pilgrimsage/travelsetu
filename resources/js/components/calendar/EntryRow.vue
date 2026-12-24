<script setup>
import { Link, router } from '@inertiajs/vue3';
import { can, MAKE } from '@/lib/access';
import { kinds } from '@/lib/calendar';
import { ask } from '@/lib/confirm';
import { money } from '@/lib/format';

const props = defineProps({ item: { type: Object, required: true } });
defineEmits(['edit']);
async function remove() {
    if (await ask(`Remove ${props.item.title}?`, { action: 'Remove', danger: true }))
        router.delete(route('calendar.destroy', props.item.event_id), { preserveScroll: true });
}
</script>

<template>
    <li class="flex items-start gap-2.5 rounded-xl border-l-[3px] bg-soft px-3 py-2" :class="`edge-${item.tone}`">
        <Icon :name="kinds[item.type]?.icon ?? 'calendar-event'" :size="16" class="mt-0.5 shrink-0 text-ink3" />
        <div class="min-w-0 flex-1 text-[12.5px]">
            <p class="font-semibold">
                <Link v-if="item.url" :href="item.url" class="hover:text-brand">{{ item.title }}</Link><template v-else>{{
                    item.title
                }}</template>
            </p>
            <p v-if="item.text" class="text-ink2">{{ item.text }}</p>
            <p v-if="item.note" class="hint">{{ item.note }}</p>
        </div>
        <div class="shrink-0 text-right text-[12px]">
            <b v-if="item.amount" class="num block">{{ money(item.amount) }}</b><span v-if="item.time" class="hint">{{ item.time }}</span
            ><span v-if="item.event_id && can('calendar', MAKE)" class="mt-0.5 flex justify-end gap-1"
                ><button
                    type="button"
                    class="p-0.5 text-mut hover:text-brand"
                    :aria-label="`Change ${item.title}`"
                    @click="$emit('edit', item)"
                >
                    <Icon name="edit" :size="14" /></button
                ><button type="button" class="p-0.5 text-mut hover:text-red" :aria-label="`Remove ${item.title}`" @click="remove">
                    <Icon name="trash" :size="14" /></button
            ></span>
        </div>
    </li>
</template>
