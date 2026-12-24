<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { number } from '@/lib/format';

const props = defineProps({
    /** [{label, value, text?, color?, href?}] */
    items: { type: Array, required: true },
    color: { type: String, default: 'var(--s3)' },
    format: { type: Function, default: number },
    empty: { type: String, default: 'Nothing to show for this period yet.' },
});
const most = computed(() => Math.max(1, ...props.items.map((item) => item.value)));
</script>

<template>
    <ul v-if="items.length" class="flex flex-col gap-1">
        <li v-for="item in items" :key="item.label">
            <component
                :is="item.href ? Link : 'div'"
                :href="item.href || undefined"
                class="-mx-2 block rounded-lg px-2 py-1.5"
                :class="item.href && 'hover:bg-soft'"
                :title="item.text"
            >
                <span class="mb-1 flex items-baseline justify-between gap-3 text-[13px]">
                    <span class="clamp-1"
                        >{{ item.label }}<span v-if="item.text" class="hint ml-1.5">{{ item.text }}</span></span
                    >
                    <b class="num font-semibold">{{ format(item.value) }}</b>
                </span>
                <span class="block h-2 rounded-r-[4px] bg-soft"
                    ><span
                        class="block h-2 rounded-r-[4px]"
                        :style="{
                            width: `${Math.max(item.value ? 1.5 : 0, (item.value / most) * 100)}%`,
                            background: item.color ?? color,
                        }"
                /></span>
            </component>
        </li>
    </ul>
    <p v-else class="hint py-6 text-center">{{ empty }}</p>
</template>
