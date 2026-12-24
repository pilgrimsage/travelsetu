<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import ChannelBadge from '@/components/ui/ChannelBadge.vue';
import { can, MAKE } from '@/lib/access';
import { time } from '@/lib/format';

/** One message. Ours are on the right, theirs on the left. */
const props = defineProps({
    message: { type: Object, required: true },
    name: { type: String, default: '' },
    channel: { type: String, default: null },
    // Photos and PDFs get a button that files them as a travel paper.
    keeps: Boolean,
});
const emit = defineEmits(['keep']);
// Of an email only the new words are shown, not the older mails underneath.
const isWhole = ref(false);
const ticks = { queued: 'Waiting to go out', sent: 'Sent', delivered: 'Delivered', read: 'Read', failed: 'Not sent' };
const retry = (id) => router.post(route('inbox.retry', id), {}, { preserveScroll: true });
const isKind = (file, kind) => file.mime?.startsWith(kind);
const canKeep = (file) =>
    props.keeps &&
    props.message.direction === 'in' &&
    ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'].includes(file.mime) &&
    file.url;
</script>

<template>
    <div class="flex" :class="message.direction === 'out' ? 'justify-end' : 'justify-start'">
        <div class="max-w-[85%] min-w-[120px] sm:max-w-[72%]">
            <div
                class="rounded-2xl px-3.5 py-2.5 text-[13.5px] leading-relaxed shadow-sm"
                :class="
                    message.direction === 'in'
                        ? 'rounded-bl-md bg-card'
                        : message.status === 'failed'
                          ? 'rounded-br-md bg-red-bg'
                          : message.author === 'user'
                            ? 'rounded-br-md bg-g100'
                            : 'rounded-br-md bg-purple-bg'
                "
            >
                <p v-if="message.subject" class="mb-1 font-semibold">{{ message.subject }}</p>
                <p v-if="message.body && message.body !== message.files?.[0]?.name" class="wrap-anywhere whitespace-pre-line">
                    {{ isWhole ? message.whole : message.body }}
                </p>
                <button
                    v-if="message.whole"
                    type="button"
                    class="link mt-1.5 text-[12px]"
                    :aria-expanded="isWhole"
                    @click="isWhole = !isWhole"
                >
                    {{ isWhole ? 'Show less' : 'Show the whole email' }}
                </button>
                <div v-for="file in message.files" :key="file.index" class="not-first:mt-2">
                    <p v-if="!file.url" class="flex items-center gap-2 rounded-xl bg-black/5 px-3 py-2 text-[12.5px] dark:bg-white/10">
                        <Icon :name="file.waiting ? 'clock' : 'alert-circle'" :size="16" />{{ file.name
                        }}{{ file.waiting ? ' is loading' : `. ${file.problem}` }}
                    </p>
                    <a v-else-if="isKind(file, 'image/')" :href="file.url" target="_blank" rel="noopener" class="block"
                        ><img :src="file.url" :alt="file.name" loading="lazy" class="max-h-64 min-h-16 rounded-xl object-contain"
                    /></a>
                    <audio
                        v-else-if="isKind(file, 'audio/') || file.mime === 'application/ogg'"
                        :src="file.url"
                        :aria-label="file.name"
                        controls
                        preload="none"
                        class="w-64 max-w-full"
                    />
                    <video v-else-if="isKind(file, 'video/')" :src="file.url" controls preload="metadata" class="max-h-64 rounded-xl" />
                    <a
                        v-else
                        :href="file.url"
                        target="_blank"
                        rel="noopener"
                        class="flex items-center gap-2 rounded-xl bg-black/5 px-3 py-2 text-[12.5px] font-medium dark:bg-white/10"
                        ><Icon name="file-text" :size="16" />{{ file.name }}</a
                    >
                    <button v-if="canKeep(file)" type="button" class="link mt-1.5 text-[12px]" @click="emit('keep', { message, file })">
                        Keep as a travel paper
                    </button>
                </div>
            </div>
            <p class="hint mt-1 flex flex-wrap items-center gap-1.5" :class="message.direction === 'out' && 'justify-end'">
                <ChannelBadge v-if="channel" :channel="channel" icon-only class="!size-4 [&_svg]:size-2.5" />
                <span>{{ message.by ?? name }}, {{ time(message.at) }}</span>
                <span
                    v-if="message.direction === 'out'"
                    class="inline-flex items-center gap-0.5"
                    :class="message.status === 'failed' ? 'text-red' : message.status === 'read' ? 'text-g600' : ''"
                    ><Icon
                        :name="message.status === 'failed' ? 'alert-circle' : message.status === 'queued' ? 'clock' : 'check'"
                        :size="12"
                    />{{ ticks[message.status] ?? message.status }}</span
                >
                <button v-if="message.status === 'failed' && can('inbox', MAKE)" type="button" class="link" @click="retry(message.id)">
                    Try again
                </button>
            </p>
            <p v-if="message.error" class="hint text-right !text-red">{{ message.error }}</p>
        </div>
    </div>
</template>
