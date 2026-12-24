<script setup>
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import OwnRuleBox from '@/components/automations/OwnRuleBox.vue';
import Empty from '@/components/ui/Empty.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { ask } from '@/lib/confirm';
import { ago, plural } from '@/lib/format';

/** The rules an agency made itself. The same card is on the Marketing page and in Settings. */
const props = defineProps({ own: { type: Object, required: true } });
const mayAdd = computed(() => props.own.may.lead || props.own.may.campaign);
const box = ref(false);
const chosen = ref(null);
const open = (rule = null) => ((chosen.value = rule), (box.value = true));
const flip = (rule, enabled) => router.post(route('rules.flip', rule.id), { enabled }, { preserveScroll: true });
const remove = async (rule) => {
    if (await ask('Remove this rule?', { text: rule.when, action: 'Remove', danger: true }))
        router.delete(route('rules.destroy', rule.id), { preserveScroll: true });
};
</script>

<template>
    <section class="card">
        <header class="flex flex-wrap items-center justify-between gap-2">
            <div class="min-w-0">
                <h2 class="h3">Your own rules</h2>
                <p class="hint">Say what has to happen, and what TravelSetu does then. A new rule starts with the next lead or message.</p>
            </div>
            <button v-if="mayAdd" type="button" class="btn btn-ghost btn-sm" @click="open()">
                <Icon name="plus" :size="15" />Add a rule
            </button>
        </header>
        <Empty
            v-if="!own.rules.length"
            small
            icon="bolt"
            title="No rule of your own yet"
            text="For example: when a lead mentions a honeymoon, put a label on it and give it to the person who knows honeymoons."
        />
        <ul v-else class="mt-2">
            <li v-for="rule in own.rules" :key="rule.id" class="flex items-start gap-3 border-t border-line py-3.5 first:border-0">
                <span
                    class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl"
                    :class="rule.enabled && rule.in_plan ? 'bg-g100 text-brand' : 'bg-soft text-mut'"
                    ><Icon :name="rule.config.about === 'campaign' ? 'speakerphone' : 'user'" :size="17"
                /></span>
                <div class="min-w-0 flex-1">
                    <p class="text-[13px] font-semibold break-words">{{ rule.when }}</p>
                    <p class="text-[12.5px] break-words text-ink2">{{ rule.then }}</p>
                    <p class="hint mt-0.5 flex flex-wrap gap-x-2.5">
                        {{
                            !rule.in_plan
                                ? 'Not part of your plan'
                                : rule.runs
                                  ? `Ran ${plural(rule.runs, 'time')}, last ${ago(rule.last_run_at)}`
                                  : 'Has not run yet'
                        }}<template v-if="own.may[rule.config.about]"
                            ><button type="button" class="link" @click="open(rule)">Change</button
                            ><button type="button" class="link" @click="remove(rule)">Remove</button></template
                        >
                    </p>
                </div>
                <Toggle
                    bare
                    :model-value="rule.enabled && rule.in_plan"
                    :label="rule.when"
                    :disabled="!own.may[rule.config.about] || !rule.in_plan"
                    @update:model-value="(enabled) => flip(rule, enabled)"
                />
            </li>
        </ul>
        <OwnRuleBox v-if="own.options" :key="chosen?.id ?? 'new'" v-model:open="box" :rule="chosen" :may="own.may" :options="own.options" />
    </section>
</template>
