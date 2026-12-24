<script setup>
import { Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Empty from '@/components/ui/Empty.vue';
import Modal from '@/components/ui/Modal.vue';
import SearchBox from '@/components/ui/SearchBox.vue';
import { can, MAKE } from '@/lib/access';
import { ago, date, money, nights, plural } from '@/lib/format';
import { versionStatus } from '@/lib/words';

const props = defineProps({ lead: { type: Object, required: true }, data: { type: Object, required: true } });
const choosing = ref(false);
const query = ref('');
const form = useForm({ template_id: null, lead_id: props.lead.id });
const templates = computed(() => {
    const q = query.value.toLowerCase();

    return props.data.templates
        .filter((t) => !q || `${t.name} ${t.destination}`.toLowerCase().includes(q))
        .sort((a, b) => (b.id === props.data.best) - (a.id === props.data.best));
});
const start = (id) => ((form.template_id = id), form.post(route('itineraries.start')));
</script>

<template>
    <section class="card">
        <header class="mb-3 flex items-center justify-between gap-2">
            <h2 class="h3">Itineraries for {{ lead.name }}</h2>
            <button v-if="can('itineraries', MAKE)" type="button" class="btn btn-cta btn-sm" @click="choosing = true">
                <Icon name="plus" :size="14" />New itinerary
            </button>
        </header>
        <Empty
            v-if="!data.versions.length"
            icon="route"
            title="No itinerary yet"
            text="Pick a ready plan, and the name, dates, people and price fill themselves in."
        />
        <ul v-else class="flex flex-col gap-2.5">
            <li
                v-for="v in data.versions"
                :key="v.id"
                class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-2xl border border-line p-4"
            >
                <span class="flex size-11 items-center justify-center rounded-xl bg-g100 text-[13px] font-bold text-brand"
                    >v{{ v.number }}</span
                >
                <div class="min-w-[180px] flex-1">
                    <Link :href="route('itineraries.show', v.id)" class="font-semibold hover:text-brand">{{ v.title }}</Link>
                    <p class="hint">
                        {{ v.ref }}, {{ nights(v.nights) }}{{ v.sent_at ? `, sent ${ago(v.sent_at)}` : `, changed ${ago(v.updated_at)}`
                        }}{{ v.views ? `, opened ${plural(v.views, 'time')}` : v.sent_at ? ', not opened yet' : '' }}
                    </p>
                    <p v-if="v.change_request" class="mt-1 rounded-lg bg-amber-bg px-2.5 py-1.5 text-[12.5px] text-amber">
                        They asked for: {{ v.change_request }}
                    </p>
                </div>
                <div class="text-right">
                    <b class="num">{{ v.total ? money(v.total, v.currency) : 'No price yet' }}</b>
                    <p v-if="v.valid_until" class="hint" :class="v.is_expired && '!text-red'">
                        {{ v.is_expired ? 'Expired on' : 'Valid until' }} {{ date(v.valid_until) }}
                    </p>
                </div>
                <span class="badge" :class="`tone-${versionStatus[v.status].tone}`">{{ versionStatus[v.status].label }}</span>
                <CopyButton v-if="v.sent_at" :text="v.page" class="btn btn-ghost btn-sm" message="The traveller's link is copied."
                    >Link</CopyButton
                >
            </li>
        </ul>
        <Modal
            v-model:open="choosing"
            title="Choose a plan to start from"
            :sub="`It becomes a copy for ${lead.name}. The master does not change.`"
            width="560px"
        >
            <SearchBox placeholder="Search plans" :wait="0" @search="(q) => (query = q)" />
            <ul class="mt-3 flex flex-col gap-1.5">
                <li v-for="t in templates" :key="t.id">
                    <button
                        type="button"
                        class="flex w-full items-center gap-3 rounded-xl border border-line px-3.5 py-2.5 text-left hover:border-g400 hover:bg-soft"
                        :disabled="form.processing"
                        @click="start(t.id)"
                    >
                        <Icon name="route" class="text-g500" /><span class="min-w-0 flex-1"
                            ><span class="block text-[13px] font-semibold">{{ t.name }}</span
                            ><span class="hint">{{
                                [t.destination, nights(t.nights), t.hotel_category].filter(Boolean).join(', ')
                            }}</span></span
                        ><span v-if="t.id === data.best" class="badge tone-green">Best match</span
                        ><span v-else-if="t.kind === 'copy'" class="badge tone-gray">Saved copy</span>
                    </button>
                </li>
                <li v-if="!templates.length" class="hint py-6 text-center">
                    No plan matches. <Link :href="route('itineraries.index')" class="link">Open Itineraries</Link> to make one.
                </li>
            </ul>
            <p v-if="form.errors.template_id || form.errors.lead_id" class="error">{{ form.errors.template_id || form.errors.lead_id }}</p>
        </Modal>
    </section>
</template>
