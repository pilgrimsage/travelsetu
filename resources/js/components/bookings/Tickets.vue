<script setup>
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import FileRows from '@/components/bookings/FileRows.vue';
import FileButton from '@/components/ui/FileButton.vue';
import Modal from '@/components/ui/Modal.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import { can, MAKE } from '@/lib/access';
import { plural } from '@/lib/format';
import { categoryNames, fileCategory } from '@/lib/items';
import { itemKinds } from '@/lib/words';

/** Every ticket and voucher, under the booking it belongs to. "only" shows one item. */
const props = defineProps({
    trip: { type: Object, required: true },
    items: { type: Array, required: true },
    files: { type: Array, required: true },
    only: { type: Number, default: null },
});
const open = defineModel('open', { type: Boolean, default: false });
const shown = computed(() => props.items.filter((item) => (props.only ? item.id === props.only : item.status !== 'cancelled')));
const missing = computed(() => (props.only ? [] : shown.value.filter((item) => item.status === 'confirmed' && !item.files.length)));
const loose = computed(() => props.files.filter((file) => !file.item_id));
const category = ref('insurance');
const upload = (files, item) =>
    router.post(
        route('bookings.files.store', props.trip.id),
        { files, category: item ? (fileCategory[item.kind] ?? 'other') : category.value, item_id: item?.id ?? null },
        { preserveScroll: true, preserveState: true, forceFormData: true },
    );
</script>

<template>
    <Modal
        v-model:open="open"
        side
        :title="only ? `Files for ${shown[0]?.name}` : 'Tickets and vouchers'"
        :sub="only ? '' : plural(files.length, 'file')"
        width="520px"
    >
        <p v-if="missing.length" class="mb-4 rounded-2xl bg-amber-bg px-4 py-3 text-[13px] text-amber">
            <b>{{ missing.length === 1 ? 'One booked item has' : `${missing.length} booked items have` }} no file yet:</b>
            {{ missing.map((item) => item.name).join(', ') }}
        </p>
        <section v-for="item in shown" :key="item.id" class="card card-sm mb-3 ring-1 ring-line">
            <header class="mb-2.5 flex items-center gap-2.5">
                <span class="flex size-8 items-center justify-center rounded-lg bg-soft text-ink3"
                    ><Icon :name="itemKinds[item.kind].icon" :size="16" /></span
                ><span class="min-w-0 flex-1"
                    ><b class="block truncate text-[13px]">{{ item.name }}</b
                    ><span class="hint">{{ item.reference ? `Reference ${item.reference}` : 'No reference yet' }}</span></span
                ><StatusBadge set="itemStatus" :value="item.status" />
            </header>
            <FileRows v-if="item.files.length" :files="item.files" :trip="trip" />
            <p v-else class="hint">No file yet.</p>
            <FileButton
                v-if="can('bookings', MAKE)"
                multiple
                :max-mb="15"
                class="btn btn-ghost btn-sm mt-2.5 w-full"
                @pick="(files) => upload(files, item)"
            />
        </section>
        <section v-if="!only" class="card card-sm ring-1 ring-line">
            <h3 class="h3 mb-1">Other papers</h3>
            <p class="hint mb-2.5">Supplier papers and internal notes never leave your team.</p>
            <FileRows v-if="loose.length" :files="loose" :trip="trip" />
            <div v-if="can('bookings', MAKE)" class="mt-2.5 flex gap-2">
                <select v-model="category" class="input input-sm" aria-label="Type of paper">
                    <option v-for="key in ['insurance', 'ticket', 'other', 'supplier', 'internal']" :key="key" :value="key">
                        {{ categoryNames[key] }}
                    </option></select
                ><FileButton multiple :max-mb="15" class="btn btn-ghost btn-sm" @pick="(files) => upload(files)" />
            </div>
        </section>
    </Modal>
</template>
