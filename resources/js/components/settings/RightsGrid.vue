<script setup>
import { levels } from '@/lib/connections';
import { groups } from '@/lib/menu';

/** What someone may do on each page. Rights the signed-in person doesn't have can't be given away. */
const props = defineProps({ disabled: Boolean, most: { type: Object, default: () => ({}) } });
const rights = defineModel({ type: Object, required: true });
const cap = (page) => props.most[page] ?? 3;
const set = (page, level) => (rights.value = { ...rights.value, [page]: level });
const all = (level) => (rights.value = Object.fromEntries(Object.keys(rights.value).map((page) => [page, Math.min(level, cap(page))])));
</script>

<template>
    <div>
        <div v-if="!disabled" class="mb-3 flex flex-wrap items-center gap-1.5">
            <span class="hint mr-1">Set all:</span
            ><button v-for="level in levels" :key="level.value" type="button" class="chip" @click="all(level.value)">
                {{ level.label }}
            </button>
        </div>
        <p class="mb-3 flex flex-wrap gap-x-4 gap-y-1 text-[12px] text-ink3">
            <span v-for="level in levels" :key="level.value" class="inline-flex items-center gap-1"
                ><Icon :name="level.icon" :size="13" /><b class="font-semibold text-ink2">{{ level.label }}</b>
                {{ level.text.toLowerCase() }}</span
            >
        </p>
        <div class="grid gap-x-8 md:grid-cols-2">
            <section v-for="group in groups" :key="group.title" class="mb-3">
                <h4 class="eyebrow mb-1">{{ group.title }}</h4>
                <div
                    v-for="item in group.items"
                    :key="item.page"
                    class="flex items-center gap-2 border-t border-line py-1.5"
                    role="radiogroup"
                    :aria-label="item.label"
                >
                    <span class="min-w-0 flex-1 truncate text-[13px]">{{ item.label }}</span>
                    <span v-if="disabled" class="badge" :class="`tone-${levels[rights[item.page] ?? 0].tone}`"
                        ><Icon :name="levels[rights[item.page] ?? 0].icon" :size="12" />{{ levels[rights[item.page] ?? 0].label }}</span
                    >
                    <span v-else class="flex gap-0.5 rounded-xl bg-soft p-0.5"
                        ><button
                            v-for="level in levels"
                            :key="level.value"
                            type="button"
                            role="radio"
                            class="flex size-8 items-center justify-center rounded-[10px] transition disabled:opacity-25"
                            :class="(rights[item.page] ?? 0) === level.value ? `tone-${level.tone} shadow-sm` : 'text-mut hover:text-ink2'"
                            :aria-checked="(rights[item.page] ?? 0) === level.value"
                            :aria-label="`${item.label}: ${level.label}`"
                            :title="level.label"
                            :disabled="level.value > cap(item.page)"
                            @click="set(item.page, level.value)"
                        >
                            <Icon :name="level.icon" :size="15" /></button
                    ></span>
                </div>
            </section>
        </div>
    </div>
</template>
