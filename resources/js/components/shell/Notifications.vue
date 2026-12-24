<script setup>
import { router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Empty from '@/components/ui/Empty.vue';
import Modal from '@/components/ui/Modal.vue';
import { ago } from '@/lib/format';
import { getJson, postJson } from '@/lib/http';

const open = defineModel('open', { type: Boolean, default: false });
const items = ref([]);
const state = ref('loading');
const filter = ref('All');

const groups = computed(() => ['All', ...new Set(items.value.map((item) => item.group))]);
const shown = computed(() => (filter.value === 'All' ? items.value : items.value.filter((item) => item.group === filter.value)));
const unread = computed(() => items.value.filter((item) => !item.read));

watch(open, async (isOpen) => {
    if (!isOpen) return;
    state.value = 'loading';
    try {
        items.value = (await getJson(route('notifications.index'))).items;
        state.value = 'ready';
    } catch {
        state.value = 'failed';
    }
});

async function markRead(list) {
    const keys = list.filter((item) => !item.read).map((item) => item.key);
    if (!keys.length) return;
    list.forEach((item) => (item.read = true));
    await postJson(route('notifications.read'), { keys }).catch(() => {});
    router.reload({ only: ['counts'] });
}
function go(item) {
    markRead([item]);
    open.value = false;
    router.visit(item.url);
}
</script>

<template>
    <Modal v-model:open="open" side width="440px" title="Notifications" sub="What needs you, across every page you can open.">
        <div class="mb-3 flex flex-wrap items-center gap-1.5">
            <button v-for="name in groups" :key="name" type="button" class="chip" :class="{ on: filter === name }" @click="filter = name">
                {{ name }}
            </button>
            <button v-if="unread.length" type="button" class="btn btn-plain btn-sm ml-auto" @click="markRead(items)">Mark all read</button>
        </div>
        <p v-if="state === 'loading'" class="sub py-8 text-center">Loading…</p>
        <p v-else-if="state === 'failed'" class="py-8 text-center text-[13px] text-red">The list did not load. Close this and try again.</p>
        <Empty
            v-else-if="!shown.length"
            icon="bell"
            title="Nothing needs you right now"
            text="New messages, due calls, overdue payments and trips at risk show up here."
        />
        <ul v-else class="-mx-2 flex flex-col gap-0.5">
            <li v-for="item in shown" :key="item.key">
                <button
                    type="button"
                    class="flex w-full items-start gap-3 rounded-xl px-3 py-2.5 text-left hover:bg-soft"
                    @click="go(item)"
                >
                    <span
                        class="mt-1.5 size-2 shrink-0 rounded-full"
                        :class="item.read ? 'bg-line' : item.tone === 'urgent' ? 'bg-coral' : 'bg-g500'"
                    />
                    <span class="min-w-0 flex-1">
                        <span class="block text-[13px]" :class="!item.read && 'font-semibold'">{{ item.title }}</span>
                        <span class="hint line-clamp-2 block">{{ item.text }}</span>
                    </span>
                    <span class="hint shrink-0">{{ ago(item.at) }}</span>
                </button>
            </li>
        </ul>
    </Modal>
</template>
