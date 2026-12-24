<script setup>
import { router } from '@inertiajs/vue3';
import { ref, watch } from 'vue';
import Empty from '@/components/ui/Empty.vue';
import Modal from '@/components/ui/Modal.vue';

/** Photos the agency uploaded before. */
defineProps({ photos: { type: Array, default: null } });
defineEmits(['pick']);
const open = defineModel('open', { type: Boolean, default: false });
const loading = ref(false);
watch(open, (isOpen) => isOpen && ((loading.value = true), router.reload({ only: ['photos'], onFinish: () => (loading.value = false) })));
</script>

<template>
    <Modal v-model:open="open" title="Your photos" sub="Everything uploaded to an itinerary before." width="720px">
        <p v-if="loading && !photos" class="hint py-10 text-center">Loading…</p>
        <Empty
            v-else-if="!photos?.length"
            icon="photo"
            title="No photo yet"
            text="Photos you add to a day or a cover are kept here, ready for the next plan."
        />
        <ul v-else class="grid grid-cols-3 gap-2.5 sm:grid-cols-4">
            <li v-for="photo in photos" :key="photo.path">
                <button
                    type="button"
                    class="block aspect-4/3 w-full overflow-hidden rounded-xl ring-1 ring-line hover:ring-2 hover:ring-g500"
                    @click="$emit('pick', photo.path)"
                >
                    <img :src="photo.url" alt="" class="size-full object-cover" loading="lazy" />
                </button>
            </li>
        </ul>
    </Modal>
</template>
