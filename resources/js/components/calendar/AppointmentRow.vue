<script setup>
import { router } from '@inertiajs/vue3';
import Menu from '@/components/ui/Menu.vue';
import { can, MAKE } from '@/lib/access';
import { dateTime } from '@/lib/format';

const props = defineProps({ item: { type: Object, required: true } });
defineEmits(['move']);
const tones = { proposed: 'purple', pending: 'amber', confirmed: 'green', done: 'gray', no_show: 'red', cancelled: 'gray' };
const names = {
    proposed: 'Proposed',
    pending: 'Pending',
    confirmed: 'Confirmed',
    done: 'Done',
    no_show: 'Did not come',
    cancelled: 'Cancelled',
};
const icons = { whatsapp_call: 'brand-whatsapp', video_call: 'headset', phone_call: 'phone', office_visit: 'building' };
const set = (status) => router.patch(route('appointments.update', props.item.id), { status }, { preserveScroll: true });
const remind = () => router.post(route('appointments.remind', props.item.id), {}, { preserveScroll: true });
</script>

<template>
    <li class="flex items-center gap-3 border-t border-line py-2.5 first:border-0">
        <span class="tone-blue flex size-9 shrink-0 items-center justify-center rounded-xl"
            ><Icon :name="icons[item.kind] ?? 'clock'" :size="17"
        /></span>
        <div class="min-w-0 flex-1">
            <p class="clamp-1 text-[13px] font-medium">{{ item.with ? `${item.with}, ${item.title}` : item.title }}</p>
            <p class="hint">
                {{ dateTime(item.starts_at) }}, {{ item.kind_label }}{{ item.host ? `, ${item.host.name}` : ''
                }}{{ item.by_ai ? ', booked by AI' : '' }}
            </p>
        </div>
        <span class="badge" :class="`tone-${tones[item.status]}`">{{ names[item.status] }}</span>
        <Menu v-if="can('calendar', MAKE) && !['done', 'cancelled', 'no_show'].includes(item.status)" width="190px">
            <template #default="{ close }">
                <button v-if="item.status !== 'confirmed'" type="button" class="item" @click="(set('confirmed'), close())">
                    <Icon name="check" />Confirm
                </button>
                <button v-if="item.lead_id" type="button" class="item" @click="(remind(), close())">
                    <Icon name="bell-ringing" />Send a reminder
                </button>
                <button type="button" class="item" @click="($emit('move', item), close())"><Icon name="clock" />Move it</button>
                <button type="button" class="item" @click="(set('done'), close())"><Icon name="circle-check" />It is done</button>
                <button type="button" class="item" @click="(set('no_show'), close())"><Icon name="user" />They did not come</button>
                <button type="button" class="item danger" @click="(set('cancelled'), close())"><Icon name="x" />Cancel it</button>
            </template>
        </Menu>
    </li>
</template>
