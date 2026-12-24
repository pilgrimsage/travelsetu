<script setup>
import { useForm } from '@inertiajs/vue3';
import { longDate, plural } from '@/lib/format';

/** Payment and cancellation terms. Saving makes a new version; old payments keep the one they agreed to. */
const props = defineProps({ terms: { type: Object, required: true }, disabled: Boolean });
const form = useForm({ lines: [...props.terms.lines] });
const save = () =>
    form.post(route('settings.terms'), {
        preserveScroll: true,
        onSuccess: () => (form.defaults({ lines: [...props.terms.lines] }), form.reset()),
    });
function move(at, by) {
    const list = [...form.lines];
    [list[at], list[at + by]] = [list[at + by], list[at]];
    form.lines = list;
}
</script>

<template>
    <form class="card" @submit.prevent="save">
        <div class="mb-3">
            <h2 class="h3">Payment and cancellation terms</h2>
            <p class="sub mt-0.5">
                Travellers agree to these before they pay. Version {{ terms.version }}, live since {{ longDate(terms.published_at)
                }}{{ terms.published_by ? `, by ${terms.published_by}` : '' }}.
            </p>
        </div>
        <ol class="flex flex-col gap-2">
            <li v-for="(line, at) in form.lines" :key="at" class="flex items-start gap-1.5">
                <span class="num w-5 pt-2.5 text-right text-[12px] text-mut">{{ at + 1 }}</span><textarea
                    v-model="form.lines[at]"
                    class="input grows !min-h-0"
                    rows="2"
                    maxlength="500"
                    :disabled="disabled"
                    :aria-label="`Line ${at + 1}`"
                /><template v-if="!disabled"
                    ><span class="flex flex-col"
                        ><button
                            type="button"
                            class="p-1 text-mut hover:text-ink disabled:opacity-30"
                            :disabled="at === 0"
                            :aria-label="`Move line ${at + 1} up`"
                            @click="move(at, -1)"
                        >
                            <Icon name="chevron-up" :size="15" /></button
                        ><button
                            type="button"
                            class="p-1 text-mut hover:text-ink disabled:opacity-30"
                            :disabled="at === form.lines.length - 1"
                            :aria-label="`Move line ${at + 1} down`"
                            @click="move(at, 1)"
                        >
                            <Icon name="chevron-down" :size="15" /></button></span
                    ><button
                        type="button"
                        class="mt-2 p-1 text-mut hover:text-red"
                        :aria-label="`Remove line ${at + 1}`"
                        @click="form.lines = form.lines.filter((_, i) => i !== at)"
                    >
                        <Icon name="trash" :size="15" /></button
                ></template>
            </li>
        </ol>
        <p v-if="form.errors.lines" class="error">{{ form.errors.lines }}</p>
        <div v-if="!disabled" class="mt-3 flex flex-wrap items-center gap-2">
            <button
                type="button"
                class="btn btn-ghost btn-sm"
                :disabled="form.lines.length >= 30"
                @click="form.lines = [...form.lines, '']"
            >
                <Icon name="plus" :size="15" />Add a line</button
            ><button class="btn btn-solid btn-sm ml-auto" :disabled="!form.isDirty || form.processing">
                Publish version {{ terms.version + 1 }}
            </button>
        </div>
        <p class="hint mt-3 border-t border-line pt-3">
            {{ plural(form.lines.length, 'line') }}. Travellers who already agreed keep the version they saw.
        </p>
    </form>
</template>
