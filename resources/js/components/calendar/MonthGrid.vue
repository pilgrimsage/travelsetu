<script setup>
import { computed } from 'vue';
import { byDay, daysBetween, kinds } from '@/lib/calendar';
import { money, today } from '@/lib/format';

/** A month, or one week, with entries written in the day. */
const props = defineProps({
    first: { type: String, required: true },
    last: { type: String, required: true },
    month: { type: String, default: null },
    items: { type: Array, required: true },
    holidays: { type: Array, default: () => [] },
    picked: { type: String, default: null },
    tall: Boolean,
});
const emit = defineEmits(['pick']);
const days = computed(() => daysBetween(props.first, props.last));
const entries = computed(() => byDay(props.items, props.first, props.last));
const closed = computed(() => byDay(props.holidays, props.first, props.last));
const max = computed(() => (props.tall ? 12 : 3));
const isFirst = (item, day, i) => item.date === day || i === 0;

function onKey(event, i) {
    const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[event.key];
    if (!step || !days.value[i + step]) return;
    event.preventDefault();
    event.currentTarget.parentElement.children[i + step]?.focus();
}
</script>

<template>
    <div>
        <div class="mb-1.5 grid grid-cols-7 text-center text-[11.5px] font-semibold text-ink3">
            <span v-for="d in ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat']" :key="d">{{ d }}</span>
        </div>
        <div class="grid grid-cols-7 gap-1 sm:gap-1.5">
            <button
                v-for="(day, i) in days"
                :key="day"
                type="button"
                class="flex min-w-0 flex-col items-stretch gap-1 rounded-xl p-1 text-left align-top ring-inset sm:p-1.5"
                :class="[
                    tall ? 'min-h-[340px]' : 'min-h-[56px] sm:min-h-[104px]',
                    month && day.slice(0, 7) !== month ? 'opacity-45' : 'bg-soft',
                    picked === day ? 'ring-2 ring-g500' : 'hover:ring-1 hover:ring-g300',
                    closed[day]?.some((h) => h.kind === 'festival') ? '!bg-purple-bg' : closed[day] ? '!bg-coral-bg' : '',
                ]"
                :aria-pressed="picked === day"
                :aria-label="`${day}, ${entries[day]?.length ?? 0} entries`"
                @click="emit('pick', day)"
                @keydown="onKey($event, i)"
            >
                <span class="flex items-center justify-between gap-1"
                    ><span
                        class="num flex size-6 items-center justify-center rounded-full text-[12px] font-semibold"
                        :class="day === today() ? 'bg-g600 text-white' : ''"
                        >{{ Number(day.slice(8)) }}</span
                    ></span
                >
                <span
                    v-for="h in closed[day]"
                    :key="h.name"
                    class="hidden truncate text-[10.5px] leading-tight font-semibold sm:block"
                    :class="h.kind === 'festival' ? 'text-purple' : 'text-coral-ink'"
                    :title="`${h.name}. ${h.note}`"
                    >{{ h.name }}{{ h.sure ? '' : ' (tentative)' }}</span
                >
                <span class="flex flex-wrap gap-0.5 sm:hidden"
                    ><i
                        v-for="item in (entries[day] ?? []).slice(0, 4)"
                        :key="item.id"
                        class="size-1.5 rounded-full"
                        :class="`dot-${item.tone}`"
                /></span>
                <template v-for="(item, at) in (entries[day] ?? []).slice(0, max)" :key="item.id">
                    <span
                        v-if="isFirst(item, day, i % 7)"
                        class="hidden min-w-0 rounded-lg border-l-[3px] px-1.5 py-1 sm:block"
                        :class="`tone-${item.tone} edge-${item.tone}`"
                        :title="`${item.title}, ${item.text ?? ''}`"
                        ><span class="flex items-center gap-1 text-[11px] leading-tight font-semibold"
                            ><Icon :name="kinds[item.type]?.icon ?? 'calendar-event'" :size="11" class="shrink-0" /><span
                                class="truncate"
                                >{{ item.title }}</span
                            ></span
                        ><span class="block truncate text-[10.5px] leading-tight opacity-80">{{
                            [item.time, item.amount ? money(item.amount) : item.text].filter(Boolean).join(', ')
                        }}</span></span
                    >
                    <span
                        v-else
                        class="hidden h-1.5 rounded-full sm:block"
                        :class="`dot-${item.tone}`"
                        :title="item.title"
                        :style="{ order: at }"
                    />
                </template>
                <span v-if="(entries[day]?.length ?? 0) > max" class="hidden text-[10.5px] font-semibold text-ink3 sm:block"
                    >+{{ entries[day].length - max }} more</span
                >
            </button>
        </div>
    </div>
</template>
