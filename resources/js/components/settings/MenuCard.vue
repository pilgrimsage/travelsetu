<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Toggle from '@/components/ui/Toggle.vue';
import { allItems } from '@/lib/menu';

/** Personal choices: only the signed-in person sees these. */
const auth = computed(() => usePage().props.auth);
const modes = {
    full: ['Icons and names', 'layout-sidebar'],
    icons: ['Icons only', 'layout-grid'],
    hidden: ['Hidden, open it when needed', 'menu-2'],
};
const mine = computed(() => auth.value.preferences.favourites ?? []);
const open = computed(() => allItems.filter((item) => (auth.value.rights[item.page] ?? 0) > 0));
const picked = computed(() => mine.value.map((page) => open.value.find((item) => item.page === page)).filter(Boolean));
const save = (data) => router.patch(route('preferences.update'), data, { preserveScroll: true, preserveState: true });
const flip = (page) => save({ favourites: mine.value.includes(page) ? mine.value.filter((p) => p !== page) : [...mine.value, page] });
const dragged = ref(null);
function put(from, to) {
    if (from === null || from === to || to < 0 || to >= picked.value.length) return;
    const list = picked.value.map((item) => item.page);
    list.splice(to, 0, ...list.splice(from, 1));
    save({ favourites: list });
}
</script>

<template>
    <section class="card">
        <h2 class="h3">Your menu</h2>
        <p class="sub mt-0.5">Only you see this. It follows you to every device.</p>
        <div class="mt-3 flex flex-col gap-1.5" role="radiogroup" aria-label="Side menu">
            <button
                v-for="([label, icon], key) in modes"
                :key="key"
                type="button"
                role="radio"
                class="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-left text-[13px]"
                :class="(auth.preferences.menu ?? 'full') === key ? 'border-g500 bg-g50 font-medium' : 'border-line hover:bg-soft'"
                :aria-checked="(auth.preferences.menu ?? 'full') === key"
                @click="save({ menu: key })"
            >
                <Icon :name="icon" :size="17" />{{ label }}
            </button>
        </div>
        <h3 class="label mt-5">Pinned at the top</h3>
        <ul v-if="picked.length" class="flex flex-col gap-1">
            <li
                v-for="(item, at) in picked"
                :key="item.page"
                class="flex items-center gap-2 rounded-xl bg-soft px-2.5 py-1.5 text-[13px]"
                draggable="true"
                @dragstart="dragged = at"
                @dragover.prevent
                @drop.prevent="(put(dragged, at), (dragged = null))"
            >
                <Icon name="grip-vertical" :size="15" class="cursor-grab text-mut" /><Icon
                    :name="item.icon"
                    :size="16"
                    class="text-ink3"
                /><span class="flex-1">{{ item.label }}</span
                ><button
                    type="button"
                    class="p-1 text-mut hover:text-ink disabled:opacity-30"
                    :disabled="at === 0"
                    :aria-label="`Move ${item.label} up`"
                    @click="put(at, at - 1)"
                >
                    <Icon name="chevron-up" :size="15" /></button
                ><button
                    type="button"
                    class="p-1 text-mut hover:text-ink disabled:opacity-30"
                    :disabled="at === picked.length - 1"
                    :aria-label="`Move ${item.label} down`"
                    @click="put(at, at + 1)"
                >
                    <Icon name="chevron-down" :size="15" /></button
                ><button type="button" class="p-1 text-mut hover:text-red" :aria-label="`Unpin ${item.label}`" @click="flip(item.page)">
                    <Icon name="x" :size="15" />
                </button>
            </li>
        </ul>
        <div class="mt-2 flex flex-wrap gap-1.5">
            <button
                v-for="item in open.filter((i) => !mine.includes(i.page))"
                :key="item.page"
                type="button"
                class="chip"
                :disabled="mine.length >= 8"
                @click="flip(item.page)"
            >
                <Icon name="plus" :size="12" />{{ item.label }}
            </button>
        </div>
        <Toggle
            class="mt-4 border-t border-line pt-4"
            :model-value="auth.preferences.bubble ?? false"
            label="Team chat bubble"
            text="Shows new team messages on every page."
            @update:model-value="(bubble) => save({ bubble })"
        />
    </section>
</template>
