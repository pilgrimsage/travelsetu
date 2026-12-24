<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Avatar from '@/components/ui/Avatar.vue';
import { can, MAKE } from '@/lib/access';
import { ago, date, money, nights, people } from '@/lib/format';

/** Everything about the traveller next to their chat. */
const props = defineProps({ chat: { type: Object, required: true } });
defineEmits(['transfer']);
const lead = computed(() => props.chat.lead);
const summary = computed(() => props.chat.ai_summary);
const reading = ref(false);
const read = () =>
    router.post(
        route('inbox.summary', props.chat.id),
        {},
        { preserveScroll: true, only: ['open'], onStart: () => (reading.value = true), onFinish: () => (reading.value = false) },
    );
const facts = computed(() => [
    ['Destination', lead.value.destination],
    ['Dates', [lead.value.travel_date && date(lead.value.travel_date), nights(lead.value.nights)].filter(Boolean).join(', ')],
    ['Travellers', people(lead.value.adults, lead.value.children)],
    ['Budget', lead.value.budget_per_person && `${money(lead.value.budget_per_person)} each`],
    ['Hotel', lead.value.hotel_category],
    ['Source', lead.value.source],
]);
const stages = ['Enquiry to Quote', 'Quote to Confirmed', 'Booking to Travel-ready', 'Travel to Repeat'];
</script>

<template>
    <section class="card !p-4.5">
        <h3 class="mb-2 flex items-center gap-2 text-[13.5px] font-semibold">
            <Icon name="sparkles" :size="16" class="text-purple" />In short<button
                v-if="can('inbox', MAKE)"
                type="button"
                class="ml-auto text-[11.5px] font-medium text-ink3 hover:text-brand"
                :disabled="reading"
                @click="read"
            >
                {{ reading ? 'Reading…' : summary ? 'Read again' : 'Read the chat' }}
            </button>
        </h3>
        <template v-if="summary">
            <p class="text-[13px] leading-relaxed text-ink2">{{ summary.summary }}</p>
            <dl class="mt-2 flex flex-col gap-1 text-[12.5px]">
                <div
                    v-for="[key, label] in [
                        ['mood', 'Mood'],
                        ['intent', 'Wants to'],
                        ['objection', 'Worry'],
                        ['next_step', 'Next'],
                    ]"
                    v-show="summary[key]"
                    :key="key"
                    class="flex gap-2"
                >
                    <dt class="w-16 shrink-0 text-ink3">{{ label }}</dt>
                    <dd class="font-medium">{{ summary[key] }}</dd>
                </div>
            </dl>
            <p class="hint mt-1.5">Read {{ ago(chat.summarised_at) }}</p>
        </template>
        <p v-else class="text-[13px] leading-relaxed text-ink2">{{ chat.story }}</p>
        <dl class="mt-3 flex flex-col gap-1.5 border-t border-line pt-3 text-[12.5px]">
            <div v-for="[label, value] in facts" :key="label" class="flex justify-between gap-3">
                <dt class="shrink-0 text-ink3">{{ label }}</dt>
                <dd class="text-right font-medium" :class="!value && 'text-mut'">{{ value || 'Not known yet' }}</dd>
            </div>
        </dl>
        <Link :href="route('leads.show', lead.id)" class="btn btn-ghost btn-sm mt-3 w-full justify-center">View full details</Link>
    </section>
    <section class="card !p-4.5">
        <h3 class="mb-2 text-[13.5px] font-semibold">Where it stands</h3>
        <div class="flex items-start justify-between gap-2">
            <div>
                <p class="text-[15px] font-semibold">{{ lead.stage.stage ? `Stage ${lead.stage.stage}` : 'Closed' }}</p>
                <p class="hint">{{ lead.stage.name }}</p>
            </div>
            <p class="text-right">
                <b class="num text-[19px] leading-none text-g600">{{ lead.score }}</b><span class="hint block">score</span>
            </p>
        </div>
        <div class="my-2.5 flex gap-1">
            <span
                v-for="(name, i) in stages"
                :key="name"
                class="h-1.5 flex-1 rounded-full"
                :class="i + 1 < lead.stage.stage ? 'bg-g300' : i + 1 === lead.stage.stage ? 'bg-g600' : 'bg-line'"
                :title="name"
            />
        </div>
        <p class="hint">{{ lead.stage.detail }}</p>
        <ul class="mt-2.5 flex flex-col gap-1.5 border-t border-line pt-2.5 text-[12.5px]">
            <li v-for="gate in lead.gates" :key="gate.label" class="flex items-center gap-2" :class="!gate.met && 'text-ink3'">
                <Icon :name="gate.met ? 'circle-check' : 'circle-dashed'" :size="15" :class="gate.met ? 'text-g500' : 'text-amber'" />{{
                    gate.label
                }}
            </li>
        </ul>
        <div class="mt-3 flex items-center gap-2.5 border-t border-line pt-3">
            <Avatar :name="lead.agent?.name ?? '?'" :photo="lead.agent?.photo" :size="32" />
            <p class="min-w-0 flex-1 text-[12.5px]">
                <b class="block truncate">{{ lead.agent?.name ?? 'Nobody yet' }}</b><span class="hint">looks after this lead</span>
            </p>
            <button v-if="can('leads', MAKE)" type="button" class="btn btn-ghost btn-sm" @click="$emit('transfer')">Change</button>
        </div>
    </section>
</template>
