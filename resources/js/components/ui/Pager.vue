<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { number } from '@/lib/format';

/** Works with a Laravel paginator as it arrives in props. */
const props = defineProps({
    page: { type: Object, required: true },
    word: { type: String, default: 'rows' },
    sizes: { type: Array, default: null },
    only: { type: Array, default: undefined },
});

const links = computed(() => (props.page.links ?? []).slice(1, -1));
function resize(event) {
    const url = new URL(window.location.href);
    url.searchParams.set('per_page', event.target.value);
    url.searchParams.delete('page');
    router.get(url.pathname + url.search, {}, { preserveScroll: true, preserveState: true, only: props.only });
}
</script>

<template>
    <div
        v-if="page.total > 0"
        class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-5 py-3 text-[12.5px] text-ink3"
    >
        <span>Showing {{ number(page.from) }} to {{ number(page.to) }} of {{ number(page.total) }} {{ word }}</span>
        <nav v-if="page.last_page > 1" class="flex items-center gap-1" aria-label="Pages">
            <Link
                v-if="page.prev_page_url"
                :href="page.prev_page_url"
                preserve-scroll
                preserve-state
                :only="only"
                class="btn btn-ghost btn-icon"
                aria-label="Previous page"
                ><Icon name="chevron-left" :size="15"
            /></Link>
            <template v-for="(link, i) in links" :key="i">
                <span v-if="!link.url" class="px-1.5">…</span>
                <Link
                    v-else
                    :href="link.url"
                    preserve-scroll
                    preserve-state
                    :only="only"
                    class="btn btn-icon hidden sm:inline-flex"
                    :class="link.active ? 'btn-solid' : 'btn-ghost'"
                    :aria-current="link.active ? 'page' : undefined"
                    >{{ link.label }}</Link
                >
            </template>
            <Link
                v-if="page.next_page_url"
                :href="page.next_page_url"
                preserve-scroll
                preserve-state
                :only="only"
                class="btn btn-ghost btn-icon"
                aria-label="Next page"
                ><Icon name="chevron-right" :size="15"
            /></Link>
        </nav>
        <label v-if="sizes" class="flex items-center gap-2">
            Rows
            <select class="input input-sm w-auto" :value="page.per_page" @change="resize">
                <option v-for="size in sizes" :key="size" :value="size">{{ size }}</option>
            </select>
        </label>
    </div>
</template>
