<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Avatar from '@/components/ui/Avatar.vue';
import { can, MAKE } from '@/lib/access';
import { dateTime, time } from '@/lib/format';
import { tags } from '@/lib/teamspace';

const props = defineProps({ message: { type: Object, required: true }, people: { type: Array, required: true } });
const me = usePage().props.auth;
const tag = computed(() => tags[props.message.tag]);
const names = computed(() => props.people.flatMap((p) => [p.name, p.name.split(' ')[0]]).sort((a, b) => b.length - a.length));
/** The text in pieces, so a name after an @ stands out. No HTML from a message is ever run. */
const pieces = computed(() => {
    if (!names.value.length || !props.message.body.includes('@')) return [{ text: props.message.body }];
    const find = new RegExp(`(@(?:${names.value.map((n) => n.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|')}))`, 'gi');

    return props.message.body
        .split(find)
        .filter(Boolean)
        .map((text) => ({ text, name: text.startsWith('@') && names.value.some((n) => n.toLowerCase() === text.slice(1).toLowerCase()) }));
});
const maker = can('teamspace', MAKE);
const task = computed(() => props.message.task);
const mayFinish = computed(
    () => maker && task.value && !task.value.done_at && [task.value.assignee?.id, props.message.by?.id].includes(me.id),
);
const late = computed(() => task.value && !task.value.done_at && task.value.due_at && new Date(task.value.due_at) < new Date());
const mayAnswer = computed(() => maker && props.message.approval === 'pending' && (props.message.by?.id !== me.id || me.isOwner));
const finish = (done) => router.patch(route('tasks.update', task.value.id), { done }, { preserveScroll: true });
const answer = (approve) => router.post(route('team-space.answer', props.message.id), { approve }, { preserveScroll: true });
</script>

<template>
    <li class="flex items-start gap-3">
        <Avatar :name="message.by?.name ?? 'Former member'" :photo="people.find((p) => p.id === message.by?.id)?.photo" :size="36" />
        <div class="min-w-0 flex-1">
            <p class="flex flex-wrap items-baseline gap-x-2">
                <b class="text-[13.5px] font-semibold">{{ message.by?.name ?? 'Former member' }}</b><span class="hint">{{
                    [message.by?.role, time(message.at)].filter(Boolean).join(', ')
                }}</span>
            </p>
            <p class="mt-0.5 text-[13.5px] leading-relaxed [overflow-wrap:anywhere] whitespace-pre-line">
                <template v-for="(piece, i) in pieces" :key="i"
                    ><b v-if="piece.name" class="font-semibold text-g700">{{ piece.text }}</b
                    ><template v-else>{{ piece.text }}</template></template
                >
            </p>
            <div v-if="tag || message.lead || task || message.approval" class="mt-1.5 flex flex-wrap items-center gap-1.5">
                <span v-if="tag" class="badge" :class="`tone-${tag.tone}`"><Icon :name="tag.icon" :size="12" />{{ tag.label }}</span>
                <component
                    :is="can('leads') ? Link : 'span'"
                    v-if="message.lead"
                    :href="can('leads') ? route('leads.show', message.lead.id) : undefined"
                    class="badge tone-purple"
                    ><Icon name="user" :size="12" />{{ message.lead.name }}</component
                >
                <span v-if="task" class="badge" :class="task.done_at ? 'tone-gray' : late ? 'tone-red' : 'tone-green'"
                    ><Icon :name="task.done_at ? 'check' : 'checklist'" :size="12" />{{
                        task.done_at
                            ? `Done by ${task.assignee?.name ?? 'someone'}`
                            : `Task for ${task.assignee?.name ?? 'nobody'}${task.due_at ? `, ${late ? 'was due' : 'due'} ${dateTime(task.due_at)}` : ''}`
                    }}</span
                >
                <button v-if="mayFinish" type="button" class="btn btn-ghost btn-sm" @click="finish(true)">
                    <Icon name="check" :size="14" />Mark done
                </button>
                <template v-if="message.approval === 'pending'">
                    <template v-if="mayAnswer"
                        ><button type="button" class="btn btn-solid btn-sm" @click="answer(true)">
                            <Icon name="check" :size="14" />Approve</button
                        ><button type="button" class="btn btn-ghost btn-sm" @click="answer(false)">Decline</button></template
                    >
                    <span v-else class="hint">Waiting for an answer</span>
                </template>
                <span v-else-if="message.approval" class="badge" :class="message.approval === 'approved' ? 'tone-green' : 'tone-red'"
                    ><Icon :name="message.approval === 'approved' ? 'circle-check' : 'circle-x'" :size="12" />{{
                        message.approval === 'approved' ? 'Approved' : 'Declined'
                    }}{{ message.approver ? ` by ${message.approver}` : '' }}</span
                >
            </div>
        </div>
    </li>
</template>
