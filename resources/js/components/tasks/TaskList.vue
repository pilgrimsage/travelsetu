<script setup>
import { Link, router } from '@inertiajs/vue3';
import { can } from '@/lib/access';
import { ago, dateTime } from '@/lib/format';

defineProps({ tasks: { type: Array, required: true }, showLead: Boolean });
const tick = (task) => router.patch(route('tasks.update', task.id), { done: !task.done_at }, { preserveScroll: true });
const remove = (task) => router.delete(route('tasks.destroy', task.id), { preserveScroll: true });
</script>

<template>
    <ul class="flex flex-col">
        <li v-for="task in tasks" :key="task.id" class="group flex items-start gap-3 border-t border-line py-2.5 first:border-0">
            <input
                type="checkbox"
                class="check mt-0.5"
                :checked="!!task.done_at"
                :aria-label="`Mark ${task.title} done`"
                @change="tick(task)"
            />
            <div class="min-w-0 flex-1">
                <p class="text-[13px]" :class="task.done_at ? 'text-mut line-through' : 'font-medium'">{{ task.title }}</p>
                <p class="hint flex flex-wrap gap-x-1.5">
                    <span v-if="task.due_at" :class="task.is_late && 'font-semibold !text-red'">{{
                        task.is_late ? `Late, ${ago(task.due_at)}` : dateTime(task.due_at)
                    }}</span>
                    <span v-if="task.assignee">{{ task.assignee.name }}</span>
                    <Link v-if="showLead && task.lead && can('leads')" :href="route('leads.show', task.lead.id)" class="link">{{
                        task.lead.name
                    }}</Link>
                </p>
                <p v-if="task.note" class="hint">{{ task.note }}</p>
            </div>
            <button
                type="button"
                class="p-1 text-mut opacity-0 group-hover:opacity-100 hover:text-red focus-visible:opacity-100"
                :aria-label="`Remove ${task.title}`"
                @click="remove(task)"
            >
                <Icon name="trash" :size="15" />
            </button>
        </li>
    </ul>
</template>
