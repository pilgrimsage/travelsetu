<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { can, MAKE } from '@/lib/access';
import { dayKey, longDate, shortDate, time, today } from '@/lib/format';

/** One list for today: your own to-dos, tasks from the team, and leads the CRM knows are due. */
const props = defineProps({ day: { type: Object, required: true } });
const maker = can('teamspace', MAKE);
const form = useForm({ title: '', day: today(), time: '' });
const done = computed(() => props.day.today.filter((item) => item.done).length);
const writing = ref(null);
const note = ref('');

const add = () =>
    form
        .transform((data) => ({ title: data.title, kind: 'personal', due_at: `${data.day || today()}T${data.time || '18:00'}` }))
        .post(route('tasks.store'), { preserveScroll: true, onSuccess: () => form.reset('title') });
const tick = (item) => router.patch(route('tasks.update', item.id), { done: !item.done }, { preserveScroll: true });
const openNote = (item) => ((note.value = item.note ?? ''), (writing.value = writing.value === item.id ? null : item.id));
const saveNote = (item) =>
    router.patch(
        route('tasks.update', item.id),
        { note: note.value || null },
        { preserveScroll: true, onSuccess: () => (writing.value = null) },
    );
const remove = (item) => router.delete(route('tasks.destroy', item.id), { preserveScroll: true });
const marks = { team: ['Team', 'tone-blue'], crm: ['Lead', 'tone-coral'] };
</script>

<template>
    <section class="card !p-5" aria-label="My day">
        <header class="mb-3 flex items-baseline justify-between">
            <h2 class="h3">My day</h2>
            <span class="hint">{{ longDate(today()).replace(/ \d{4}$/, '') }}</span>
        </header>
        <form v-if="maker" class="mb-3 grid gap-2" @submit.prevent="add">
            <input
                v-model="form.title"
                class="input input-sm"
                maxlength="500"
                placeholder="What do you need to do?"
                aria-label="New to-do"
            />
            <div class="flex gap-2">
                <input v-model="form.time" type="time" class="input input-sm min-w-0 flex-1" aria-label="Time" /><input
                    v-model="form.day"
                    type="date"
                    class="input input-sm min-w-0 flex-1"
                    :min="today()"
                    aria-label="Day"
                /><button type="submit" class="btn btn-cta btn-sm" :disabled="!form.title.trim() || form.processing" aria-label="Add">
                    <Icon name="plus" :size="15" />
                </button>
            </div>
            <p v-if="form.errors.title || form.errors.due_at" class="error">{{ form.errors.title || form.errors.due_at }}</p>
        </form>
        <p v-if="!day.today.length" class="hint py-4 text-center">Nothing planned for today yet.</p>
        <ul class="rows">
            <li v-for="item in day.today" :key="item.id" class="group !items-start !gap-2.5 !py-2.5">
                <input
                    v-if="item.source !== 'crm'"
                    type="checkbox"
                    class="check mt-0.5"
                    :checked="item.done"
                    :disabled="!maker"
                    :aria-label="`${item.title}: done`"
                    @change="tick(item)"
                />
                <span v-else class="mt-0.5 flex size-[18px] shrink-0 items-center justify-center text-coral"
                    ><Icon name="alarm" :size="16"
                /></span>
                <div class="min-w-0 flex-1">
                    <p class="text-[13px] leading-snug" :class="item.done && 'text-mut line-through'">
                        <b v-if="item.due_at && !item.late && dayKey(item.due_at) === today()" class="num mr-1 font-semibold">{{
                            time(item.due_at)
                        }}</b><component
                            :is="item.url && can('leads') ? Link : 'span'"
                            :href="item.url && can('leads') ? item.url : undefined"
                            :class="item.url && 'hover:underline'"
                            >{{ item.title }}</component
                        >
                    </p>
                    <p
                        v-if="marks[item.source] || item.late || (item.source === 'team' && item.from)"
                        class="mt-0.5 flex flex-wrap items-center gap-1.5"
                    >
                        <span v-if="marks[item.source]" class="badge !px-1.5 !py-0 !text-[10.5px]" :class="marks[item.source][1]">{{
                            marks[item.source][0]
                        }}</span><span v-if="item.source === 'team' && item.from" class="hint">from {{ item.from }}</span
                        ><span v-if="item.late" class="hint !text-red">late since {{ shortDate(item.due_at) }}</span>
                    </p>
                    <p v-if="item.note && writing !== item.id" class="hint mt-0.5 whitespace-pre-line">{{ item.note }}</p>
                    <form v-if="writing === item.id" class="mt-2 grid gap-1.5" @submit.prevent="saveNote(item)">
                        <textarea
                            v-model="note"
                            class="input input-sm"
                            rows="3"
                            maxlength="2000"
                            placeholder="A note about this"
                            aria-label="Note"
                        />
                        <div class="flex gap-1.5">
                            <button class="btn btn-solid btn-sm">Save</button
                            ><button type="button" class="btn btn-plain btn-sm" @click="writing = null">Cancel</button
                            ><button
                                v-if="item.source === 'own'"
                                type="button"
                                class="btn btn-plain btn-sm ml-auto text-red"
                                @click="remove(item)"
                            >
                                Remove
                            </button>
                        </div>
                    </form>
                </div>
                <button
                    v-if="maker && item.source !== 'crm'"
                    type="button"
                    class="p-1 text-mut hover:text-brand"
                    :aria-label="`Note for ${item.title}`"
                    title="Note"
                    :aria-expanded="writing === item.id"
                    @click="openNote(item)"
                >
                    <Icon name="edit" :size="15" />
                </button>
            </li>
        </ul>
        <p class="mt-3 flex justify-center gap-4 rounded-xl bg-soft px-3 py-2 text-[12.5px]">
            <span
                >Done today <b class="num">{{ done }}</b></span
            ><span
                >Left <b class="num">{{ day.left }}</b></span
            >
        </p>
        <template v-if="day.coming.length">
            <p class="eyebrow mt-4 mb-1">Coming up</p>
            <ul class="rows">
                <li v-for="item in day.coming" :key="item.id" class="!items-start !gap-2.5 !py-2">
                    <input
                        type="checkbox"
                        class="check mt-0.5"
                        :disabled="!maker"
                        :aria-label="`${item.title}: done`"
                        @change="tick(item)"
                    />
                    <p class="min-w-0 flex-1 text-[13px] leading-snug">
                        <b class="num mr-1 font-semibold">{{ shortDate(item.due_at) }}</b>{{ item.title
                        }}<span v-if="item.source === 'team' && item.from" class="hint block">from {{ item.from }}</span>
                    </p>
                </li>
            </ul>
        </template>
    </section>
</template>
