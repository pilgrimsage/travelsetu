<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Business from '@/components/account/Business.vue';
import Card from '@/components/account/Card.vue';
import Legal from '@/components/account/Legal.vue';
import Payouts from '@/components/account/Payouts.vue';
import Profile from '@/components/account/Profile.vue';
import PageHead from '@/components/ui/PageHead.vue';
import { can, CHECK } from '@/lib/access';

const props = defineProps({
    tab: { type: String, required: true },
    tabs: { type: Array, required: true },
    desk: { type: Object, required: true },
});
const views = {
    profile: ['My profile', 'user', Profile],
    business: ['Business', 'building', Business],
    card: ['Digital card', 'id-badge', Card],
    legal: ['Legal and tax', 'file-certificate', Legal],
    payouts: ['Payouts', 'building-bank', Payouts],
};
const view = computed(() => views[props.tab][2]);
</script>

<template>
    <PageHead title="Account" sub="Your profile, your business and how you get paid." />
    <nav class="card card-sm scroll-thin mb-4 flex gap-1 overflow-x-auto !p-1.5" aria-label="Account">
        <Link
            v-for="key in tabs"
            :key="key"
            :href="route('account.show', key)"
            class="tab-pill"
            :class="{ on: tab === key }"
            :aria-current="tab === key ? 'page' : undefined"
            preserve-scroll
            ><Icon :name="views[key][1]" :size="15" />{{ views[key][0] }}</Link
        >
    </nav>
    <component :is="view" :key="tab" :desk="desk" :checks="can('settings', CHECK)" />
</template>
