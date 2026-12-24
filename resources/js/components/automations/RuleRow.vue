<script setup>
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import Toggle from '@/components/ui/Toggle.vue';
import { ago, plural } from '@/lib/format';

/** One "when this, do that" rule with its switch and its numbers. */
const props = defineProps({ rule: { type: Object, required: true }, url: { type: String, required: true }, disabled: Boolean });
const isOff = computed(() => props.disabled || !props.rule.in_plan);
const isOn = computed(() => props.rule.enabled && props.rule.in_plan);
const names = {
    amount: 'Amount',
    hours: 'Hours',
    days: 'Days',
    cost_per_lead: 'Highest cost for a lead',
    min_leads: 'Only after this many leads',
    bookings: 'Bookings',
    percent: 'Raise by, in %',
    max_daily: 'Highest budget a day',
    spend: 'Spend',
};
const editing = ref(false);
const error = ref('');
const config = reactive({ ...props.rule.config });
const save = (data) =>
    router.patch(route(props.url, props.rule.id), data, {
        preserveScroll: true,
        onSuccess: () => ((editing.value = false), (error.value = '')),
        onError: (errors) => (error.value = Object.values(errors)[0]),
    });
const open = () => (Object.assign(config, props.rule.config), (editing.value = !editing.value));
</script>

<template>
    <li class="border-t border-line py-3.5 first:border-0">
        <div class="flex items-start gap-3">
            <span
                class="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-xl"
                :class="isOn ? 'bg-g100 text-brand' : 'bg-soft text-mut'"
                ><Icon name="bolt" :size="17"
            /></span>
            <div class="min-w-0 flex-1">
                <p class="text-[13px] font-semibold">{{ rule.when }}</p>
                <p class="text-[12.5px] text-ink2">{{ rule.then }}</p>
                <p class="hint mt-0.5 flex flex-wrap gap-x-2">
                    {{
                        !rule.in_plan
                            ? 'Not part of your plan'
                            : rule.runs
                              ? `Ran ${plural(rule.runs, 'time')}, last ${ago(rule.last_run_at)}`
                              : 'Has not run yet'
                    }}<button
                        v-if="Object.keys(rule.config).length && !isOff"
                        type="button"
                        class="link"
                        :aria-expanded="editing"
                        @click="open"
                    >
                        Change the numbers
                    </button>
                </p>
            </div>
            <Toggle bare :model-value="isOn" :label="rule.when" :disabled="isOff" @update:model-value="(enabled) => save({ enabled })" />
        </div>
        <form v-if="editing" class="mt-3 ml-12 flex flex-wrap items-end gap-3" @submit.prevent="save({ config })">
            <label v-for="(value, key) in config" :key="key" class="w-40"
                ><span class="label">{{ names[key] ?? key }}</span
                ><input v-model.number="config[key]" type="number" min="1" step="any" class="input input-sm" required /></label
            ><button class="btn btn-solid btn-sm">Save</button>
            <p v-if="error" class="error w-full">{{ error }}</p>
        </form>
    </li>
</template>
