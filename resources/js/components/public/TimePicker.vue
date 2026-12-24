<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { longDate, shortDate, weekday } from '@/lib/format';

/** Pick a day, then one of the free times on it. The times come from the server. */
defineProps({
    days: { type: Array, default: () => [] },
    slots: { type: Array, default: () => [] },
    error: { type: String, default: '' },
});
const at = defineModel('at', { type: String, default: null });
const day = ref(null);
const busy = ref(false);
// The same zone can have two names, so the clocks are compared.
const zone = computed(() => usePage().props.agency.timezone);
const clock = (timeZone) => new Date().toLocaleString('en-GB', { timeZone });
const isElsewhere = computed(() => clock(zone.value) !== clock(undefined));

function pick(value) {
    day.value = value;
    at.value = null;
    busy.value = true;
    router.reload({ data: { day: value }, only: ['slots'], onFinish: () => (busy.value = false) });
}
defineExpose({ again: () => day.value && pick(day.value) });
</script>

<template>
    <div>
        <p v-if="!days.length" class="hint">There are no free times right now. Please call or write to us.</p>
        <div v-else class="scroll-thin -mx-1 flex gap-2 overflow-x-auto px-1 pt-1 pb-3" role="group" aria-label="Day">
            <button
                v-for="value in days"
                :key="value"
                type="button"
                class="flex min-w-16 shrink-0 flex-col items-center rounded-2xl border px-2 py-2.5"
                :class="day === value ? 'border-g700 bg-g700 text-white' : 'border-line hover:border-g400'"
                :aria-pressed="day === value"
                :aria-label="longDate(value)"
                @click="pick(value)"
            >
                <span class="text-[12px]" :class="day === value ? 'text-g200' : 'text-ink3'">{{ weekday(value) }}</span><b
                    class="num text-[19px] leading-tight"
                    >{{ Number(value.slice(8)) }}</b
                ><span class="text-[11.5px]" :class="day === value ? 'text-g200' : 'text-ink3'">{{ shortDate(value).split(' ')[1] }}</span>
            </button>
        </div>
        <div v-if="day" class="mt-1" aria-live="polite">
            <p class="mb-2 font-medium">{{ longDate(day) }}</p>
            <div class="grid grid-cols-3 gap-2 sm:grid-cols-4" :class="{ 'opacity-50': busy }">
                <button
                    v-for="slot in slots"
                    :key="slot.at"
                    type="button"
                    class="btn num"
                    :class="at === slot.at ? 'btn-solid' : 'btn-ghost'"
                    :disabled="busy"
                    :aria-pressed="at === slot.at"
                    @click="at = slot.at"
                >
                    {{ slot.time }}
                </button>
            </div>
            <p v-if="!busy && !slots.length" class="hint">The last time on this day was just taken. Pick another day.</p>
        </div>
        <p v-if="error" class="error" role="alert">{{ error }}</p>
        <p v-if="days.length && isElsewhere" class="hint mt-2">Times are on the clock of {{ zone.split('/').pop().replace('_', ' ') }}.</p>
    </div>
</template>
