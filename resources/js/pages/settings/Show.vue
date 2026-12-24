<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import Ads from '@/components/settings/Ads.vue';
import AiCosts from '@/components/settings/AiCosts.vue';
import Automations from '@/components/settings/Automations.vue';
import Booking from '@/components/settings/Booking.vue';
import Connections from '@/components/settings/Connections.vue';
import Itinerary from '@/components/settings/Itinerary.vue';
import Marketing from '@/components/settings/Marketing.vue';
import Other from '@/components/settings/Other.vue';
import Plan from '@/components/settings/Plan.vue';
import Pricing from '@/components/settings/Pricing.vue';
import Team from '@/components/settings/Team.vue';
import PageHead from '@/components/ui/PageHead.vue';
import { can, CHECK, MAKE } from '@/lib/access';

const props = defineProps({ tab: { type: String, required: true }, desk: { type: Object, required: true } });
const tabs = {
    connections: ['Connections', 'plug-connected', Connections],
    marketing: ['Marketing', 'speakerphone', Marketing],
    ads: ['New leads', 'target', Ads],
    booking: ['Booking', 'calendar', Booking],
    pricing: ['Pricing', 'tag', Pricing],
    itinerary: ['Itinerary', 'route', Itinerary],
    automations: ['Automations', 'bolt', Automations],
    ai: ['AI and costs', 'sparkles', AiCosts],
    team: ['Team', 'users', Team],
    plan: ['Plan', 'diamond', Plan],
    other: ['Other', 'adjustments', Other],
};
const view = computed(() => tabs[props.tab][2]);
</script>

<template>
    <PageHead title="Settings" sub="Connections, prices, availability and your team. This is all the setup you need." />
    <nav class="card card-sm scroll-thin mb-4 flex gap-1 overflow-x-auto !p-1.5" aria-label="Settings">
        <Link
            v-for="([label, icon], key) in tabs"
            :key="key"
            :href="route('settings.show', key)"
            class="tab-pill"
            :class="{ on: tab === key }"
            :aria-current="tab === key ? 'page' : undefined"
            preserve-scroll
            ><Icon :name="icon" :size="15" />{{ label }}</Link
        >
    </nav>
    <p v-if="!can('settings', CHECK)" class="mb-4 flex items-center gap-2 rounded-xl bg-soft px-3.5 py-2.5 text-[13px] text-ink2">
        <Icon name="eye" :size="16" />You can look at everything here. Changing it needs checker rights.
    </p>
    <component :is="view" :key="tab" :desk="desk" :checks="can('settings', CHECK)" :makes="can('settings', MAKE)" />
</template>
