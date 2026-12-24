<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import FileButton from '@/components/ui/FileButton.vue';
import { postJson } from '@/lib/http';
import { notice } from '@/lib/notice';
import { channels } from '@/lib/words';

const props = defineProps({
    conversation: { type: Object, required: true },
    templates: { type: Array, default: () => [] },
    only: { type: Array, default: undefined },
});
const form = useForm({ body: '', subject: '', template_id: '', files: [] });
const thinking = ref(false);
const isEmail = computed(() => props.conversation.channel === 'email');
const isEmpty = computed(() => !form.body.trim() && !form.template_id && !form.files.length);
const needsTemplate = computed(() => !props.conversation.can_write_freely && props.conversation.channel === 'whatsapp');
watch(
    () => props.conversation.id,
    () => form.reset(),
);

function send() {
    if (isEmpty.value || form.processing) return;
    form.transform((data) => ({ ...data, template_id: data.template_id || null, subject: data.subject || null })).post(
        route('inbox.send', props.conversation.id),
        { preserveScroll: true, only: props.only, forceFormData: form.files.length > 0, onSuccess: () => form.reset() },
    );
}
async function suggest() {
    thinking.value = true;
    try {
        form.body = (await postJson(route('inbox.suggest', props.conversation.id))).text;
    } catch (error) {
        notice(error.message, 'error');
    }
    thinking.value = false;
}
defineExpose({ fill: (text) => (form.body = text) });
</script>

<template>
    <form class="rounded-2xl bg-card p-2.5 shadow-md ring-1 ring-line" @submit.prevent="send">
        <div v-if="needsTemplate" class="mb-2 rounded-xl bg-amber-bg px-3 py-2 text-[12.5px] text-amber">
            They last wrote more than 24 hours ago. WhatsApp puts your text inside your approved message, or you can pick a template.
            <select v-model="form.template_id" class="input input-sm mt-1.5" aria-label="Template">
                <option value="">Write my own text</option>
                <option v-for="t in templates" :key="t.id" :value="t.id">{{ t.name }}: {{ t.body.slice(0, 70) }}</option>
            </select>
        </div>
        <input
            v-if="isEmail"
            v-model="form.subject"
            class="mb-1 w-full bg-transparent px-2 py-1 text-[13px] font-medium outline-none"
            placeholder="Subject"
            aria-label="Subject"
        />
        <textarea
            v-model="form.body"
            rows="2"
            class="[field-sizing:content] max-h-48 min-h-12 w-full resize-none bg-transparent px-2 py-1.5 text-[13.5px] outline-none"
            :placeholder="`Write on ${channels[conversation.channel]?.label ?? 'this channel'}. Enter sends, Shift and Enter makes a new line.`"
            aria-label="Message"
            @keydown.enter.exact.prevent="send"
        />
        <p v-if="form.errors.body || form.errors.files" class="error px-2">{{ form.errors.body || form.errors.files }}</p>
        <div v-if="form.files.length" class="flex flex-wrap gap-1.5 px-1 pb-1.5">
            <span v-for="(file, i) in form.files" :key="i" class="badge tone-gray"
                >{{ file.name
                }}<button type="button" aria-label="Remove file" @click="form.files.splice(i, 1)"><Icon name="x" :size="11" /></button
            ></span>
        </div>
        <div class="flex items-center gap-1.5">
            <FileButton
                accept="image/*,.pdf,.doc,.docx"
                multiple
                class="btn btn-icon btn-ghost"
                aria-label="Attach a file"
                @pick="(files) => (form.files = [...form.files, ...files].slice(0, 5))"
                ><Icon name="file-plus" :size="17"
            /></FileButton>
            <button
                v-if="conversation.kind !== 'supplier'"
                type="button"
                class="btn btn-ghost btn-sm"
                :disabled="thinking"
                @click="suggest"
            >
                <Icon name="sparkles" :size="14" />{{ thinking ? 'Writing…' : 'Write it for me' }}
            </button>
            <slot />
            <button class="btn btn-cta btn-sm ml-auto" :disabled="form.processing || isEmpty"><Icon name="send" :size="14" />Send</button>
        </div>
    </form>
</template>
