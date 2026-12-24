<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Avatar from '@/components/ui/Avatar.vue';
import { can, MAKE } from '@/lib/access';
import { dateTime, plural } from '@/lib/format';

/** Open tasks: what waits for me, then what the rest of the team is on. */
const props = defineProps({ work: { type: Array, required: true } });
const me = usePage().props.auth.id;
const maker = can('teamspace', MAKE);
const mine = computed(() => props.work.filter((task) => task.assignee?.id === me));
const others = computed(() => props.work.filter((task) => task.assignee?.id !== me));
const finish = (task) => router.patch(route('tasks.update', task.id), { done: true }, { preserveScroll: true });
</script>

<template>
    <section class="card !p-5" aria-label="My work">
        <header class="mb-2 flex items-baseline justify-between">
            <h2 class="h3">My work</h2>
            <span class="hint">{{ mine.length }} open</span>
        </header>
        <p v-if="!mine.length" class="hint py-4 text-center">Nothing is waiting for you.</p>
        <ul class="rows">
            <li v-for="task in mine" :key="task.id" class="!items-start !gap-2.5 !py-2.5">
                <input type="checkbox" class="check mt-0.5" :disabled="!maker" :aria-label="`${task.title}: done`" @change="finish(task)" />
                <div class="min-w-0 flex-1 text-[13px] leading-snug">
                    <p class="font-medium">{{ task.title }}</p>
                    <p class="hint">
                        <span v-if="task.from">from {{ task.from }}</span
                        ><span v-if="task.due_at" :class="task.late && '!text-red'"
                            >{{ task.from ? ', ' : '' }}{{ task.late ? 'was due' : 'due' }} {{ dateTime(task.due_at) }}</span
                        >
                    </p>
                    <Link v-if="task.lead && can('leads')" :href="task.url" class="link text-[12px]">{{ task.lead.name }}</Link>
                </div>
            </li>
        </ul>
        <header class="mt-5 mb-2 flex items-baseline justify-between">
            <h2 class="h3">Team work</h2>
            <span class="hint">{{ plural(others.length, 'task') }}</span>
        </header>
        <p v-if="!others.length" class="hint py-2 text-center">Nobody else has an open task.</p>
        <ul class="rows">
            <li v-for="task in others" :key="task.id" class="!items-start !gap-2.5 !py-2">
                <Avatar :name="task.assignee?.name ?? '?'" :size="26" />
                <p class="min-w-0 flex-1 text-[13px] leading-snug">
                    {{ task.title
                    }}<span class="hint block" :class="task.late && '!text-red'"
                        >{{ task.assignee?.name
                        }}{{ task.due_at ? `, ${task.late ? 'was due' : 'due'} ${dateTime(task.due_at)}` : '' }}</span
                    >
                </p>
            </li>
        </ul>
    </section>
</template>
