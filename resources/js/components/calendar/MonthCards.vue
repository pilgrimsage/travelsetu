<script setup>
import { computed } from 'vue';
import { byDay, monthsBetween } from '@/lib/calendar';
import { monthName, plural, today } from '@/lib/format';

/** Three to twelve months as small cards. A dot is an entry, a filled day is a holiday. */
const props = defineProps({
    first: { type: String, required: true },
    last: { type: String, required: true },
    items: { type: Array, required: true },
    holidays: { type: Array, default: () => [] },
    picked: { type: String, default: null },
});
defineEmits(['pick', 'zoom']);
const months = computed(() => monthsBetween(props.first, props.last));
const entries = computed(() => byDay(props.items, months.value[0].first, months.value.at(-1).days.at(-1)));
const closed = computed(() => byDay(props.holidays, months.value[0].first, months.value.at(-1).days.at(-1)));
const names = (day) =>
    [...(closed.value[day] ?? []).map((h) => h.name), ...(entries.value[day] ?? []).map((e) => e.title)].slice(0, 6).join(', ');
</script>

<template>
    <div class="grid gap-3 sm:grid-cols-2" :class="months.length > 6 ? 'lg:grid-cols-3 2xl:grid-cols-4' : 'lg:grid-cols-3'">
        <section v-for="month in months" :key="month.key" class="rounded-2xl bg-soft p-3">
            <button
                type="button"
                class="mb-1.5 flex w-full items-center justify-between text-[13px] font-semibold hover:text-brand"
                @click="$emit('zoom', month.first)"
            >
                {{ monthName(month.first) }}<Icon name="chevron-right" :size="14" />
            </button>
            <div class="grid grid-cols-7 text-center text-[10px] font-semibold text-mut">
                <span v-for="(d, i) in ['S', 'M', 'T', 'W', 'T', 'F', 'S']" :key="i">{{ d }}</span>
            </div>
            <div class="grid grid-cols-7 gap-0.5">
                <span v-for="n in month.blanks" :key="`b${n}`" />
                <button
                    v-for="day in month.days"
                    :key="day"
                    type="button"
                    class="flex aspect-square flex-col items-center justify-center rounded-lg text-[11px] ring-inset hover:bg-card"
                    :class="[
                        day === today() && 'bg-g600 !text-white',
                        day !== today() && closed[day]?.some((h) => h.kind === 'festival')
                            ? 'bg-purple-bg font-semibold text-purple'
                            : day !== today() && closed[day]
                              ? 'bg-coral-bg font-semibold text-coral-ink'
                              : '',
                        picked === day && 'ring-2 ring-g500',
                        (day < first || day > last) && 'opacity-30',
                    ]"
                    :title="names(day) || undefined"
                    :aria-label="`${day}, ${plural(entries[day]?.length ?? 0, 'entry', 'entries')}`"
                    @click="$emit('pick', day)"
                >
                    <span class="num leading-none">{{ Number(day.slice(8)) }}</span>
                    <span class="mt-0.5 flex h-1.5 gap-px"
                        ><i
                            v-for="item in (entries[day] ?? []).slice(0, 3)"
                            :key="item.id"
                            class="size-1 rounded-full"
                            :class="day === today() ? 'bg-white' : `dot-${item.tone}`"
                    /></span>
                </button>
            </div>
        </section>
    </div>
</template>
