<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref, watch } from 'vue';
import LeadPicker from '@/components/ui/LeadPicker.vue';
import Modal from '@/components/ui/Modal.vue';
import { can } from '@/lib/access';
import { today } from '@/lib/format';
import { tags } from '@/lib/teamspace';

/** Write to a channel, name people with @, and turn a message into a task. */
const props = defineProps({ channel: { type: Object, required: true }, people: { type: Array, required: true } });
const emit = defineEmits(['sent']);
const form = useForm({ body: '', tag: '', task_for: '', due: '', lead: null });
const box = ref(null);
const picking = ref(false);
const asked = ref(null);
const at = ref(0);
const found = computed(() =>
    asked.value === null ? [] : props.people.filter((p) => p.name.toLowerCase().includes(asked.value.toLowerCase())).slice(0, 6),
);
watch(
    () => props.channel.id,
    () => (form.reset(), (asked.value = null)),
);
watch(
    () => form.task_for,
    (who) => (form.due = who && !form.due ? `${today()}T18:00` : who ? form.due : ''),
);

function look() {
    const before = form.body.slice(0, box.value.selectionStart);
    const match = before.match(/(?:^|\s)@([\p{L}]*(?: [\p{L}]*)?)$/u);
    asked.value = match ? match[1] : null;
    at.value = 0;
    grow();
}
function grow() {
    box.value.style.height = 'auto';
    box.value.style.height = `${Math.min(box.value.scrollHeight, 160)}px`;
}
async function name(person) {
    const caret = box.value.selectionStart;
    const start = form.body.slice(0, caret).lastIndexOf('@');
    form.body = `${form.body.slice(0, start)}@${person.name} ${form.body.slice(caret).trimStart()}`;
    asked.value = null;
    await nextTick();
    box.value.focus();
    box.value.setSelectionRange(start + person.name.length + 2, start + person.name.length + 2);
}
function key(event) {
    if (found.value.length) {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            at.value = (at.value + (event.key === 'ArrowDown' ? 1 : -1) + found.value.length) % found.value.length;

            return;
        }
        if (event.key === 'Enter' || event.key === 'Tab') {
            event.preventDefault();

            return name(found.value[at.value]);
        }
        if (event.key === 'Escape') return (asked.value = null);
    }
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();
        send();
    }
}
function send() {
    if (!form.body.trim() || form.processing) return;
    form.transform((data) => ({
        body: data.body,
        tag: data.tag || null,
        task_for: data.task_for || null,
        due_at: data.task_for ? data.due || null : null,
        lead_id: data.lead?.id ?? null,
    })).post(route('team-space.post', props.channel.id), {
        preserveScroll: true,
        onSuccess: async () => {
            form.reset();
            await nextTick();
            grow();
            emit('sent');
        },
    });
}
</script>

<template>
    <form class="relative border-t border-line p-3 sm:p-4" @submit.prevent="send">
        <ul
            v-if="found.length"
            class="absolute bottom-full left-4 z-10 mb-1 w-64 rounded-xl border border-line bg-card p-1 shadow-lg"
            role="listbox"
            aria-label="People"
            @mousedown.prevent
        >
            <li v-for="(person, i) in found" :key="person.id" role="option" :aria-selected="i === at">
                <button
                    type="button"
                    class="w-full rounded-lg px-3 py-1.5 text-left text-[13px]"
                    :class="i === at && 'bg-soft'"
                    @click="name(person)"
                >
                    <b class="font-semibold">{{ person.name }}</b><span class="hint ml-2">{{ person.role }}</span>
                </button>
            </li>
        </ul>
        <textarea
            ref="box"
            v-model="form.body"
            rows="1"
            maxlength="3000"
            class="input resize-none"
            :placeholder="`Write to ${channel.name}. Use @name to call someone.`"
            :aria-label="`Message to ${channel.name}`"
            @input="look"
            @keydown="key"
            @blur="asked = null"
        />
        <p v-if="form.errors.body || form.errors.task_for || form.errors.due_at" class="error">
            {{ form.errors.body || form.errors.task_for || form.errors.due_at }}
        </p>
        <div class="mt-2 flex flex-wrap items-center gap-2">
            <select v-model="form.tag" class="input input-sm w-auto" aria-label="Label">
                <option value="">No label</option>
                <option v-for="(tag, value) in tags" :key="value" :value="value">{{ tag.label }}</option>
            </select>
            <select v-model="form.task_for" class="input input-sm w-auto" aria-label="Make it a task for">
                <option value="">No task</option>
                <option v-for="p in people" :key="p.id" :value="p.id">Task for {{ p.name }}</option>
            </select>
            <input v-if="form.task_for" v-model="form.due" type="datetime-local" class="input input-sm w-auto" aria-label="Due" />
            <button v-if="form.lead" type="button" class="chip on" @click="form.lead = null">
                <Icon name="user" :size="13" />{{ form.lead.name }}<Icon name="x" :size="13" />
            </button>
            <button v-else-if="can('leads')" type="button" class="btn btn-plain btn-sm" @click="picking = true">
                <Icon name="link" :size="14" />Link a lead
            </button>
            <button type="submit" class="btn btn-cta btn-sm ml-auto" :disabled="form.processing || !form.body.trim()">
                <Icon name="send" :size="15" />Send
            </button>
        </div>
        <Modal v-model:open="picking" title="Which lead is this about?" width="440px"
            ><LeadPicker :open="false" @pick="(lead) => ((form.lead = lead), (picking = false))"
        /></Modal>
    </form>
</template>
