<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { can } from '@/lib/access';
import { allItems, groups } from '@/lib/menu';

defineProps({ iconsOnly: Boolean });
const page = usePage();
const favourites = computed(() => page.props.auth?.preferences?.favourites ?? []);
const pinned = computed(() =>
    favourites.value.map((key) => allItems.find((item) => item.page === key)).filter((item) => item && can(item.page)),
);
const visible = computed(() =>
    groups.map((group) => ({ ...group, items: group.items.filter((item) => can(item.page)) })).filter((group) => group.items.length),
);
const sections = computed(() =>
    pinned.value.length ? [{ title: 'Favourites', items: pinned.value, isPinned: true }, ...visible.value] : visible.value,
);

// "page.url" is read so the active item follows every visit.
const isActive = (item) => page.url && route().current(item.match);
const count = (item) => (item.count ? page.props.counts?.[item.count] : 0);

function pin(item) {
    const next = favourites.value.includes(item.page)
        ? favourites.value.filter((key) => key !== item.page)
        : [...favourites.value, item.page].slice(-8);
    router.patch(route('preferences.update'), { favourites: next }, { preserveScroll: true, preserveState: true, only: ['auth', 'flash'] });
}
</script>

<template>
    <nav class="flex flex-col gap-0.5" aria-label="Main menu">
        <template v-for="group in sections" :key="group.title">
            <p v-if="!iconsOnly" class="eyebrow mx-3 mt-3.5 mb-1 first:mt-0">{{ group.title }}</p>
            <hr v-else class="mx-3 my-2 border-line first:hidden" />
            <div v-for="item in group.items" :key="(group.isPinned ? 'pin-' : '') + item.page" class="group/item relative">
                <Link
                    :href="route(item.route)"
                    class="flex items-center gap-3 rounded-xl px-3.5 py-2 text-[13.5px] transition"
                    :class="[
                        isActive(item)
                            ? 'bg-linear-150 from-g600 to-g700 font-medium text-white shadow-md'
                            : 'text-ink2 hover:bg-card hover:shadow-sm',
                        iconsOnly && 'justify-center px-0',
                    ]"
                    :aria-current="isActive(item) ? 'page' : undefined"
                    :title="iconsOnly ? item.label : undefined"
                >
                    <Icon :name="item.icon" :size="19" :class="!isActive(item) && 'text-ink3'" />
                    <span :class="iconsOnly ? 'sr-only' : 'flex-1'">{{ item.label }}</span>
                    <span
                        v-if="count(item) && !iconsOnly"
                        class="rounded-full px-2 text-[11px] leading-[18px] font-semibold"
                        :class="isActive(item) ? 'bg-white/25 text-white' : item.loud ? 'bg-cta text-white' : 'bg-g100 text-brand'"
                        >{{ count(item) }}</span
                    >
                    <span v-else-if="count(item)" class="absolute top-1.5 right-3 size-2 rounded-full bg-coral" />
                </Link>
                <button
                    v-if="!iconsOnly && !count(item)"
                    type="button"
                    class="absolute top-1/2 right-2 -translate-y-1/2 rounded-md p-1 opacity-0 group-hover/item:opacity-100 focus-visible:opacity-100"
                    :class="isActive(item) ? 'text-white' : 'text-mut hover:text-brand'"
                    :aria-label="favourites.includes(item.page) ? `Unpin ${item.label}` : `Pin ${item.label}`"
                    @click="pin(item)"
                >
                    <Icon :name="favourites.includes(item.page) ? 'x' : 'star'" :size="14" />
                </button>
            </div>
        </template>
    </nav>
</template>
