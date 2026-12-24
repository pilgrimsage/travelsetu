<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import { getJson } from '@/lib/http';

/** Find a lead by name, phone, email, place or reference. */
const props = defineProps({
    open: { type: Boolean, default: true },
    picked: { type: Object, default: null },
    placeholder: { type: String, default: 'Search name, phone or email' },
    source: { type: String, default: 'lookup.leads' },
});
const emit = defineEmits(['pick']);
const text = ref('');
const items = ref([]);
const busy = ref(false);
let timer = null;
let request = null;

async function find() {
    request?.abort();
    request = new AbortController();
    busy.value = true;
    try {
        items.value = (
            await getJson(
                route(props.source, { q: text.value, ...(props.open && props.source === 'lookup.leads' ? { open: 1 } : {}) }),
                request.signal,
            )
        ).items;
        busy.value = false;
    } catch (error) {
        if (error.name !== 'AbortError') busy.value = false;
    }
}
watch(text, () => {
    clearTimeout(timer);
    timer = setTimeout(find, 250);
});
onBeforeUnmount(() => (clearTimeout(timer), request?.abort()));
</script>

<template>
    <div>
        <p v-if="picked" class="flex items-center gap-2.5 rounded-xl bg-g50 px-3.5 py-2.5 text-[13px]">
            <Icon name="user-check" :size="16" class="text-g500" /><span class="min-w-0 flex-1"
                ><b>{{ picked.name }}</b
                ><span class="hint block truncate">{{ picked.text }}</span></span
            ><button type="button" class="link" @click="emit('pick', null)">Change</button>
        </p>
        <template v-else>
            <label class="relative block"
                ><Icon name="search" :size="16" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-mut" /><input
                    v-model="text"
                    type="search"
                    class="input !pl-9"
                    :placeholder="placeholder"
                    :aria-label="placeholder"
                    autocomplete="off"
                    @focus="items.length || find()"
            /></label>
            <ul v-if="items.length" class="scroll-thin mt-1.5 max-h-60 overflow-y-auto rounded-xl border border-line p-1">
                <li v-for="item in items" :key="item.id">
                    <button type="button" class="w-full rounded-lg px-3 py-2 text-left hover:bg-soft" @click="emit('pick', item)">
                        <span class="block text-[13px] font-semibold">{{ item.name }}</span><span class="hint block truncate">{{
                            item.text
                        }}</span>
                    </button>
                </li>
            </ul>
            <p v-else-if="text && !busy" class="hint mt-2">Nobody found.</p>
        </template>
    </div>
</template>
