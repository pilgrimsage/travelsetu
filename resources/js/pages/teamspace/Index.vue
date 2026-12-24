<script setup>
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import MyDay from '@/components/teamspace/MyDay.vue';
import MyWork from '@/components/teamspace/MyWork.vue';
import TeamComposer from '@/components/teamspace/TeamComposer.vue';
import TeamMessage from '@/components/teamspace/TeamMessage.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { can, MAKE } from '@/lib/access';
import { dayKey, longDate, plural, today } from '@/lib/format';
import { getJson } from '@/lib/http';
import { setQuery } from '@/lib/query';

const props = defineProps({
    channels: Array,
    open: Object,
    messages: Array,
    hasMore: Boolean,
    people: Array,
    day: Object,
    work: Array,
    stamp: String,
});
const LIVE = ['channels', 'open', 'messages', 'hasMore', 'day', 'work', 'stamp', 'counts'];
const me = computed(() => usePage().props.auth);
const maker = can('teamspace', MAKE);
const panel = ref(localStorage.getItem('team-panel') || '');
const creating = ref(false);
const list = ref(null);
const team = useForm({ name: '' });

const teams = computed(() => props.channels.filter((c) => c.kind === 'team'));
const colleagues = computed(() =>
    props.people.filter((p) => p.id !== me.value.id).map((p) => ({ ...p, channel: props.channels.find((c) => c.user_id === p.id) })),
);
const mine = computed(() => props.work.filter((t) => t.assignee?.id === me.value.id).length);
const unread = computed(() => props.channels.reduce((sum, c) => sum + c.unread, 0));
const days = computed(() => {
    const groups = [];
    for (const message of props.messages) {
        const key = dayKey(message.at);
        if (groups.at(-1)?.key !== key)
            groups.push({ key, title: key === today() ? 'Today' : longDate(key).replace(/ \d{4}$/, ''), messages: [] });
        groups.at(-1).messages.push(message);
    }

    return groups;
});
const show = (key) => ((panel.value = panel.value === key ? '' : key), localStorage.setItem('team-panel', panel.value));
const go = (id) => setQuery({ c: id, pages: null });
const write = (person) => (person.channel ? go(person.channel.id) : router.post(route('team-space.direct', person.id)));
const firstUnread = () => props.channels.find((c) => c.unread);
const toEnd = async () => (await nextTick(), list.value && (list.value.scrollTop = list.value.scrollHeight));
const makeTeam = () => team.post(route('team-space.channels.store'), { onSuccess: () => (creating.value = false) });
const setBubble = (on) => router.patch(route('preferences.update'), { bubble: on }, { preserveScroll: true, only: ['auth'] });
const pages = () => Number(new URLSearchParams(window.location.search).get('pages') ?? 1);

let timer = null;
async function look() {
    if (document.visibilityState !== 'visible') return;
    try {
        const { stamp } = await getJson(route('team-space.poll'));
        if (stamp !== props.stamp) router.reload({ only: LIVE });
    } catch {
        /* Try again on the next round. */
    }
}
onMounted(() => (toEnd(), (timer = setInterval(look, 7000))));
onBeforeUnmount(() => clearInterval(timer));
watch(() => [props.open?.id, props.messages.at(-1)?.id, panel.value], toEnd);
</script>

<template>
    <Head title="Team Space" />
    <header class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div class="min-w-0 flex-1 basis-80">
            <h1 class="title">Team Space</h1>
            <p class="sub mt-1">Talk with your team about work. Names only, no phone numbers are shared.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <label class="btn btn-ghost cursor-pointer"
                ><input type="checkbox" class="check" :checked="me.preferences.bubble" @change="setBubble($event.target.checked)" />Show on
                all pages</label
            >
            <button
                type="button"
                class="btn"
                :class="panel === 'work' ? 'btn-solid' : 'btn-ghost'"
                :aria-pressed="panel === 'work'"
                @click="show('work')"
            >
                <Icon name="checklist" />My work<b v-if="mine" class="num">{{ mine }}</b>
            </button>
            <button
                type="button"
                class="btn"
                :class="panel === 'day' ? 'btn-solid' : 'btn-ghost'"
                :aria-pressed="panel === 'day'"
                @click="show('day')"
            >
                <Icon name="sun" />My day<b v-if="day.left" class="num">{{ day.left }}</b>
            </button>
        </div>
    </header>

    <div class="grid items-start gap-4 lg:grid-cols-[224px_minmax(0,1fr)]" :class="panel && 'xl:grid-cols-[224px_minmax(0,1fr)_312px]'">
        <nav class="card scroll-thin flex gap-1 overflow-x-auto !p-2.5 max-lg:order-1 lg:block" aria-label="Channels">
            <p class="eyebrow mx-2.5 mt-1.5 mb-1.5 flex items-center justify-between max-lg:hidden">
                Teams<button
                    v-if="me.isOwner"
                    type="button"
                    class="rounded-md p-0.5 hover:text-brand"
                    aria-label="Make a team"
                    title="Make a team"
                    @click="(team.reset(), (creating = true))"
                >
                    <Icon name="plus" :size="15" />
                </button>
            </p>
            <button
                v-for="c in teams"
                :key="c.id"
                type="button"
                class="flex shrink-0 items-center gap-2.5 rounded-xl px-2.5 py-2 text-left text-[13.5px] lg:w-full"
                :class="open?.id === c.id ? 'bg-g100 font-semibold text-brand' : 'hover:bg-soft'"
                :aria-current="open?.id === c.id ? 'true' : undefined"
                @click="go(c.id)"
            >
                <Icon :name="c.icon || 'hash'" :size="17" class="text-ink3" /><span class="min-w-0 flex-1 truncate">{{ c.name }}</span
                ><span v-if="c.unread" class="tab-count">{{ c.unread }}</span>
            </button>
            <p class="eyebrow mx-2.5 mt-4 mb-1.5 max-lg:hidden">People</p>
            <button
                v-for="p in colleagues"
                :key="p.id"
                type="button"
                class="flex shrink-0 items-center gap-2.5 rounded-xl px-2.5 py-1.5 text-left text-[13.5px] lg:w-full"
                :class="p.channel && open?.id === p.channel.id ? 'bg-g100 font-semibold text-brand' : 'hover:bg-soft'"
                :disabled="!p.channel && !maker"
                @click="write(p)"
            >
                <span class="relative"
                    ><Avatar :name="p.name" :photo="p.photo" :size="26" /><span
                        v-if="p.online"
                        class="absolute -right-0.5 -bottom-0.5 size-2.5 rounded-full border-2 border-card bg-g500"
                        title="Here now" /></span
                ><span class="min-w-0 flex-1 truncate">{{ p.name }}</span
                ><span v-if="p.channel?.unread" class="tab-count">{{ p.channel.unread }}</span>
            </button>
            <p v-if="!colleagues.length" class="hint mx-2.5 max-lg:hidden">
                Nobody else yet. <Link v-if="can('settings')" :href="route('settings.show', 'team')" class="link">Invite your team</Link>
            </p>
            <button
                v-if="unread"
                type="button"
                class="mt-3 flex w-full items-center gap-2.5 rounded-xl bg-soft px-2.5 py-2 text-[13px] max-lg:hidden"
                @click="go(firstUnread().id)"
            >
                <Icon name="mail" :size="16" />{{ plural(unread, 'unread message') }}
            </button>
            <p class="hint mx-2.5 mt-4 mb-1.5 leading-relaxed max-lg:hidden">Work talk only. Only the owner can make a team.</p>
        </nav>

        <section
            v-if="open"
            class="card card-flush flex h-[min(70dvh,720px)] min-h-[460px] flex-col max-lg:order-2"
            :aria-label="open.name"
        >
            <header class="flex items-center gap-2.5 border-b border-line px-5 py-3.5">
                <Icon :name="open.kind === 'team' ? open.icon || 'hash' : 'user'" :size="18" class="text-ink3" />
                <h2 class="h3">{{ open.name }}</h2>
                <span class="hint">{{ open.kind === 'team' ? plural(people.length, 'person', 'people') : 'only the two of you' }}</span>
            </header>
            <div ref="list" class="scroll-thin flex-1 overflow-y-auto px-5 py-4" tabindex="0" aria-live="polite">
                <button
                    v-if="hasMore"
                    type="button"
                    class="btn btn-ghost btn-sm mx-auto mb-4 flex"
                    @click="setQuery({ pages: pages() + 1 })"
                >
                    Show older messages
                </button>
                <Empty
                    v-if="!messages.length"
                    small
                    icon="messages"
                    title="No messages here yet"
                    text="Say what you are working on, or ask for help."
                />
                <template v-for="group in days" :key="group.key"
                    ><p
                        class="my-3 flex items-center gap-3 text-[11.5px] text-mut before:h-px before:flex-1 before:bg-line after:h-px after:flex-1 after:bg-line first:mt-0"
                    >
                        {{ group.title }}
                    </p>
                    <ul class="grid gap-4">
                        <TeamMessage v-for="message in group.messages" :key="message.id" :message="message" :people="people" /></ul
                ></template>
            </div>
            <TeamComposer v-if="maker" :channel="open" :people="people" @sent="toEnd" />
        </section>

        <aside v-if="panel" class="max-lg:order-3 max-xl:lg:col-span-2">
            <MyDay v-if="panel === 'day'" :day="day" /><MyWork v-else :work="work" />
        </aside>
    </div>

    <Modal v-model:open="creating" title="Make a team" sub="Everyone in your agency can read and write in it." width="420px">
        <form id="team-form" @submit.prevent="makeTeam">
            <Field v-slot="{ id, invalid }" label="Name" :error="team.errors.name"
                ><input :id="id" v-model="team.name" class="input" maxlength="40" placeholder="Visa desk" :aria-invalid="invalid"
            /></Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="creating = false">Cancel</button
            ><button form="team-form" class="btn btn-cta" :disabled="team.processing || !team.name.trim()">Make it</button></template
        >
    </Modal>
</template>
