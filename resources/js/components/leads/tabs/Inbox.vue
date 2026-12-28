<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Composer from '@/components/chat/Composer.vue';
import Thread from '@/components/chat/Thread.vue';
import ChannelBadge from '@/components/ui/ChannelBadge.vue';
import Empty from '@/components/ui/Empty.vue';
import { can, MAKE } from '@/lib/access';

const props = defineProps({ lead: { type: Object, required: true }, data: { type: Object, required: true } });
const active = ref(props.data.conversations[0]?.id);
const current = computed(() => props.data.conversations.find((c) => c.id === active.value) ?? props.data.conversations[0]);
const names = computed(() => Object.fromEntries(props.data.conversations.map((c) => [c.id, c.channel])));
</script>

<template>
    <section class="card">
        <header class="mb-3 flex flex-wrap items-center gap-2">
            <h2 class="h3 mr-auto">Every message, from every channel</h2>
            <Link v-if="current" :href="route('inbox', { c: current.id })" class="btn btn-ghost btn-sm"
                ><Icon name="external-link" :size="14" />Open in the inbox</Link
            >
        </header>
        <Empty
            v-if="!data.conversations.length"
            icon="message"
            title="No conversation yet"
            text="Messages will appear here when a conversation starts on a connected channel."
        />
        <template v-else>
            <Thread :messages="data.messages" :name="lead.name" :channels="names" class="max-h-[56vh] min-h-48 rounded-2xl bg-soft p-4">
                <template v-if="!data.messages.length" #top
                    ><p class="hint my-auto text-center">Nothing was written yet. Say hello.</p></template
                >
            </Thread>
            <template v-if="can('inbox', MAKE) && current">
                <div class="my-3 flex flex-wrap items-center gap-1.5">
                    <span class="hint">Answer on</span
                    ><button
                        v-for="c in data.conversations"
                        :key="c.id"
                        type="button"
                        class="rounded-full"
                        :class="c.id === current.id ? 'ring-2 ring-g500' : 'opacity-60 hover:opacity-100'"
                        :aria-pressed="c.id === current.id"
                        @click="active = c.id"
                    >
                        <ChannelBadge :channel="c.channel" />
                    </button>
                </div>
                <Composer :conversation="current" :only="['data', 'lead', 'tabCounts', 'counts']" />
            </template>
        </template>
    </section>
</template>
