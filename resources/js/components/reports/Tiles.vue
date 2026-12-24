<script setup>
import { Link } from '@inertiajs/vue3';
import { number } from '@/lib/format';

/** [{key, label, count, percent?, icon, tone, href}] */
defineProps({ tiles: { type: Array, required: true } });
</script>

<template>
    <ul class="grid grid-cols-2 gap-2 xl:grid-cols-4">
        <li v-for="tile in tiles" :key="tile.key">
            <Link
                :href="tile.href"
                class="flex h-full flex-col justify-between gap-1.5 rounded-2xl px-3.5 py-3 transition hover:brightness-95"
                :class="`tone-${tile.tone}`"
            >
                <span class="flex items-start gap-1.5 text-[12.5px] leading-tight font-semibold"
                    ><Icon :name="tile.icon" :size="14" class="mt-px shrink-0" />{{ tile.label }}</span
                >
                <span class="flex items-baseline justify-between"
                    ><b class="num text-[21px] leading-none font-semibold text-ink">{{ number(tile.count) }}</b
                    ><span v-if="tile.percent !== undefined" class="num text-[12px] opacity-80">{{ tile.percent }}%</span></span
                >
            </Link>
        </li>
    </ul>
</template>
