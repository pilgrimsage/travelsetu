<script setup>
import { router } from '@inertiajs/vue3';
import { can, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { fileSize } from '@/lib/format';
import { categoryNames } from '@/lib/items';

const props = defineProps({ files: { type: Array, required: true }, trip: { type: Object, required: true } });
async function remove(file) {
    if (await ask(`Remove ${file.name}?`, { action: 'Remove', danger: true }))
        router.delete(route('bookings.files.destroy', [props.trip.id, file.id]), { preserveScroll: true, preserveState: true });
}
</script>

<template>
    <ul class="flex flex-col gap-2">
        <li v-for="file in files" :key="file.id" class="flex items-center gap-3 rounded-xl border border-line px-3 py-2">
            <Icon :name="file.mime?.startsWith('image/') ? 'photo' : 'file-text'" :size="18" class="shrink-0 text-ink3" />
            <span class="min-w-0 flex-1"
                ><a :href="file.url" target="_blank" rel="noopener" class="block truncate text-[13px] font-medium hover:text-brand">{{
                    file.name
                }}</a
                ><span class="hint"
                    >{{ categoryNames[file.category] }}, {{ fileSize(file.size)
                    }}{{ file.for_traveller ? '' : ', never sent to travellers' }}</span
                ></span
            >
            <button
                v-if="can('bookings', MAKE)"
                type="button"
                class="btn btn-ghost btn-icon"
                :aria-label="`Remove ${file.name}`"
                @click="remove(file)"
            >
                <Icon name="trash" :size="15" />
            </button>
        </li>
    </ul>
</template>
