<script setup>
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { getJson } from '@/lib/http';

const text = ref('');
const groups = ref([]);
const open = ref(false);
const busy = ref(false);
const failed = ref(false);
const at = ref(-1);
const box = ref(null);
const input = ref(null);
let timer = null;
let controller = null;

const flat = () => groups.value.flatMap((group) => group.items);

watch(text, (value) => {
    clearTimeout(timer);
    controller?.abort();
    at.value = -1;
    if (value.trim().length < 2) {
        groups.value = [];
        open.value = false;
        return;
    }
    timer = setTimeout(async () => {
        controller = new AbortController();
        busy.value = true;
        try {
            groups.value = (await getJson(route('search', { q: value.trim() }), controller.signal)).groups;
            failed.value = false;
            open.value = true;
        } catch (error) {
            if (error.name !== 'AbortError') {
                failed.value = true;
                open.value = true;
            }
        } finally {
            busy.value = false;
        }
    }, 220);
});

function go(item) {
    open.value = false;
    text.value = '';
    router.visit(item.url);
}
function onKey(event) {
    const items = flat();
    if (event.key === 'Escape') open.value = false;
    if (!items.length) return;
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        at.value = (at.value + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
    }
    if (event.key === 'Enter' && at.value >= 0) go(items[at.value]);
}
const onOutside = (event) => !box.value?.contains(event.target) && (open.value = false);
const onSlash = (event) => {
    if (
        event.key === '/' &&
        !/INPUT|TEXTAREA|SELECT/.test(document.activeElement?.tagName ?? '') &&
        !document.activeElement?.isContentEditable
    ) {
        event.preventDefault();
        input.value?.focus();
    }
};
onMounted(() => {
    document.addEventListener('click', onOutside);
    document.addEventListener('keydown', onSlash);
});
onBeforeUnmount(() => {
    document.removeEventListener('click', onOutside);
    document.removeEventListener('keydown', onSlash);
});
</script>

<template>
    <div ref="box" class="relative w-full">
        <Icon name="search" :size="16" class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-mut" />
        <input
            ref="input"
            v-model="text"
            type="search"
            class="h-10 w-full rounded-xl bg-card pr-3 pl-10 text-[13px] shadow-sm outline-none focus:ring-2 focus:ring-g500"
            placeholder="Search leads, trips, customers…"
            aria-label="Search everything"
            role="combobox"
            :aria-expanded="open"
            aria-controls="search-results"
            @focus="open = groups.length > 0"
            @keydown="onKey"
        />
        <Transition name="pop">
            <div
                v-if="open"
                id="search-results"
                class="absolute inset-x-0 top-12 z-40 max-h-[70vh] min-w-[300px] overflow-y-auto rounded-2xl bg-card p-2 shadow-lg ring-1 ring-line"
                role="listbox"
            >
                <p v-if="failed" class="p-4 text-center text-[13px] text-red">The search did not answer. Please try again.</p>
                <p v-else-if="!groups.length" class="p-4 text-center text-[13px] text-ink3">
                    {{ busy ? 'Searching…' : `Nothing found for “${text}”.` }}
                </p>
                <template v-for="group in groups" :key="group.title">
                    <p class="eyebrow px-3 pt-2 pb-1">{{ group.title }}</p>
                    <button
                        v-for="item in group.items"
                        :key="item.url"
                        type="button"
                        role="option"
                        :aria-selected="flat()[at]?.url === item.url"
                        class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-left hover:bg-soft"
                        :class="flat()[at]?.url === item.url && 'bg-soft'"
                        @click="go(item)"
                    >
                        <span class="min-w-0 flex-1"
                            ><span class="clamp-1 block text-[13px] font-medium">{{ item.title }}</span
                            ><span class="hint clamp-1 block">{{ item.text }}</span></span
                        >
                        <span v-if="item.badge" class="badge tone-gray">{{ item.badge }}</span>
                    </button>
                </template>
            </div>
        </Transition>
    </div>
</template>
