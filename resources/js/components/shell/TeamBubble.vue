<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { can, MAKE } from '@/lib/access';
import { dateTime } from '@/lib/format';
import { getJson } from '@/lib/http';

/** Team Space in the corner of every page, for people who switched it on. */
const page = usePage();
const open = ref(false);
const data = ref(null);
const unread = ref(page.props.counts?.team ?? 0);
const here = computed(() => page.url && !route().current('team-space*'));
let timer = null;

async function look() {
    if (document.visibilityState !== 'visible' || !here.value) return;
    try {
        const fresh = await getJson(route('team-space.poll', open.value ? { full: 1 } : {}));
        unread.value = fresh.unread;
        if (open.value) data.value = fresh;
    } catch {
        /* Try again on the next round. */
    }
}
const toggle = () => ((open.value = !open.value), open.value && look());
const finish = (task) =>
    router.patch(route('tasks.update', task.id), { done: true }, { preserveScroll: true, preserveState: true, onSuccess: look });
onMounted(() => (timer = setInterval(look, 30000)));
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <div v-if="here" class="fixed right-5 bottom-5 z-30 print:hidden" @keydown.esc="open = false">
        <Transition name="pop">
            <section
                v-if="open"
                class="card scroll-thin absolute right-0 bottom-16 max-h-[70dvh] w-[320px] max-w-[calc(100vw-40px)] overflow-y-auto !p-4 shadow-xl"
                aria-label="Team Space"
            >
                <p class="eyebrow mb-1">My work</p>
                <p v-if="!data?.work.length" class="hint py-2">{{ data ? 'Nothing is waiting for you.' : 'Loading' }}</p>
                <ul v-else class="rows">
                    <li v-for="task in data.work" :key="task.id" class="!items-start !gap-2.5 !py-2">
                        <input
                            type="checkbox"
                            class="check mt-0.5"
                            :disabled="!can('teamspace', MAKE)"
                            :aria-label="`${task.title}: done`"
                            @change="finish(task)"
                        />
                        <p class="min-w-0 flex-1 text-[13px] leading-snug">
                            {{ task.title
                            }}<span class="hint block" :class="task.late && '!text-red'"
                                >{{ task.from ? `from ${task.from}` : '' }}{{ task.due_at ? `, due ${dateTime(task.due_at)}` : '' }}</span
                            >
                        </p>
                    </li>
                </ul>
                <p class="eyebrow mt-3 mb-1">Unread</p>
                <p v-if="!data?.messages.length" class="hint py-2">Nothing new.</p>
                <ul v-else class="rows">
                    <li v-for="m in data.messages" :key="m.id" class="!p-0">
                        <Link
                            :href="route('team-space', { c: m.channel_id })"
                            class="block w-full py-2 text-[13px] leading-snug hover:opacity-80"
                            ><b class="font-semibold">{{ m.by }}</b
                            ><span v-if="m.channel" class="hint"> in {{ m.channel }}</span
                            ><span class="block text-ink2">{{ m.body }}</span></Link
                        >
                    </li>
                </ul>
                <Link :href="route('team-space')" class="btn btn-cta mt-3 w-full">Open Team Space</Link>
            </section>
        </Transition>
        <button
            type="button"
            class="deep relative flex size-13 items-center justify-center rounded-full shadow-lg"
            :aria-expanded="open"
            :aria-label="unread ? `Team Space, ${unread} unread` : 'Team Space'"
            @click="toggle"
        >
            <Icon :name="open ? 'x' : 'messages'" :size="22" /><span
                v-if="unread && !open"
                class="absolute -top-1 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-cta px-1 text-[11px] font-semibold text-white"
                >{{ unread }}</span
            >
        </button>
    </div>
</template>
