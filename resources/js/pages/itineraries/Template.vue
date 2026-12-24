<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { changeDays, usePhotos } from '@/components/itineraries/editor';
import LookPanel from '@/components/itineraries/LookPanel.vue';
import Paper from '@/components/itineraries/Paper.vue';
import PhotoLibrary from '@/components/itineraries/PhotoLibrary.vue';
import StartBox from '@/components/itineraries/StartBox.vue';
import Field from '@/components/ui/Field.vue';
import Menu from '@/components/ui/Menu.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import { can, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { ago, money, plural } from '@/lib/format';
import { blanks, buildDocument, completeContent, copyOf } from '@/lib/itinerary';
import { useUnsaved } from '@/lib/unsaved';

const props = defineProps({ template: Object, mayEdit: Boolean, lengths: Array, price: Object, photos: Array, desk: Object });
const isMaster = computed(() => props.template.kind === 'master');
const allowed = computed(() => props.mayEdit && can('itineraries', MAKE));
const read = (t) => ({
    name: t.name,
    nickname: t.nickname,
    category: t.category,
    destination: t.destination,
    hotel_category: t.hotel_category,
    content: completeContent(t.content),
    options: { ...copyOf(props.desk.defaults), design: t.design },
    adults: 2,
    children: 0,
    currency: null,
    base_price: null,
});
const draft = reactive(read(props.template));
const clean = ref(JSON.stringify(draft));
const isDirty = computed(() => JSON.stringify(draft) !== clean.value);
const editing = ref(allowed.value && new URLSearchParams(usePage().url.split('?')[1]).has('edit'));
const saving = ref(false);
const errors = ref({});
const reset = () => (Object.assign(draft, read(props.template)), (clean.value = JSON.stringify(draft)), (errors.value = {}));
watch(() => [props.template.id, props.template.updated_at], reset);
useUnsaved(() => isDirty.value && !saving.value);

const doc = computed(() => buildDocument(draft, props.desk, { isPlan: true }));
const look = computed(() => props.desk.designs[draft.options.design]);
const nights = computed(() => draft.content.days.length - 1);
const { busy, library, upload, choose, pick } = usePhotos(() => draft.content);

function save(after) {
    if (!isDirty.value) return after?.();
    saving.value = true;
    const { content, name, destination, hotel_category, options } = copyOf(draft);
    const own = isMaster.value ? {} : { nickname: draft.nickname, category: draft.category };
    // A master has no traveller in it. A saved copy keeps the details it was saved with.
    router.patch(
        route('itineraries.templates.update', props.template.id),
        {
            content: isMaster.value ? { ...content, trip: undefined } : content,
            name,
            destination,
            hotel_category,
            design: options.design,
            ...own,
        },
        {
            preserveScroll: true,
            onSuccess: () => ((errors.value = {}), after?.()),
            onError: (found) => (errors.value = found),
            onFinish: () => (saving.value = false),
        },
    );
}
const finish = () => save(() => (editing.value = false));
async function discard() {
    if (!isDirty.value || (await ask('Drop your changes?', { action: 'Drop them', danger: true }))) (reset(), (editing.value = false));
}
const box = reactive({ start: false, length: false });
const newNights = ref(props.template.nights + 1);
// The copy opens on this same page, so it has to start afresh.
const duplicate = (values = {}) =>
    router.post(route('itineraries.templates.duplicate', props.template.id), values, { preserveState: 'errors' });
const addLength = () => duplicate({ nights: newNights.value });
async function remove() {
    if (
        await ask(`Remove ${props.template.nickname || props.template.name}?`, {
            text: 'Itineraries already made from it stay as they are.',
            action: 'Remove',
            danger: true,
        })
    )
        router.delete(route('itineraries.templates.destroy', props.template.id));
}
const plan = computed(() => ({
    id: props.template.id,
    name: props.template.nickname || props.template.name,
    lengths: props.lengths.length ? [...props.lengths].sort((a, b) => (b.id === props.template.id) - (a.id === props.template.id)) : null,
}));
</script>

<template>
    <PageHead
        :title="template.nickname || template.name"
        :back="{ href: route('itineraries.index', { tab: isMaster ? 'masters' : 'copies' }), label: 'Itineraries' }"
    >
        <template #sub
            ><span class="flex flex-wrap items-center gap-2"
                ><span class="badge" :class="isMaster ? 'tone-green' : 'tone-purple'"
                    ><Icon :name="isMaster ? 'crown' : 'copy'" :size="12" />{{
                        template.is_admin_only ? 'Base for new masters' : isMaster ? 'Master plan' : 'Saved copy'
                    }}</span
                ><span>{{ template.destination }}, {{ plural(template.nights, 'night') }}</span
                ><span v-if="template.for" class="hint">made for {{ template.for }}</span
                ><span v-if="template.source" class="hint">from {{ template.source }}</span
                ><span class="hint">changed {{ ago(template.updated_at) }}</span></span
            ></template
        >
        <button v-if="allowed && !editing" type="button" class="btn btn-ghost" @click="editing = true"><Icon name="pencil" />Edit</button>
        <button v-if="editing" type="button" class="btn btn-solid" :disabled="saving" @click="finish">
            <Icon name="check" />Done editing
        </button>
        <Menu width="200px"
            ><template #trigger="{ toggle }"
                ><button type="button" class="btn btn-ghost" @click.stop="toggle">
                    <Icon name="download" />Download<Icon name="chevron-down" :size="14" /></button></template
            ><a
                v-for="(label, format) in { pdf: 'PDF', word: 'Word', excel: 'Excel' }"
                :key="format"
                :href="route('itineraries.templates.download', [template.id, format])"
                class="item"
                download
                ><Icon name="file-text" />{{ label }}</a
            ></Menu
        >
        <Menu v-if="allowed" width="220px"
            ><button type="button" class="item" @click="duplicate()"><Icon name="copy" />Duplicate</button
            ><button v-if="isMaster && !template.is_admin_only" type="button" class="item" @click="box.length = true">
                <Icon name="calendar-plus" />Add another length</button
            ><template v-if="!template.is_admin_only"
                ><hr />
                <button type="button" class="item danger" @click="remove"><Icon name="trash" />Remove</button></template
            ></Menu
        >
        <button
            v-if="!template.is_admin_only && can('itineraries', MAKE)"
            type="button"
            class="btn btn-cta"
            @click="save(() => (box.start = true))"
        >
            <Icon name="user-plus" />Use for a traveller
        </button>
    </PageHead>

    <p v-if="template.is_admin_only" class="mb-4 rounded-2xl bg-g50 px-4 py-3 text-[13px] text-brand">
        <b>This plan is never sent.</b> New masters start with its included list, notes and closing words. Change them here once, and every
        new master has them.
    </p>
    <div v-if="editing" class="card mb-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <Field v-if="isMaster" v-slot="{ id }" label="Plan name" :error="errors.name"
                ><input :id="id" v-model="draft.name" class="input input-sm" maxlength="160"
            /></Field>
            <template v-else
                ><Field v-slot="{ id }" label="Name of this copy" :error="errors.nickname"
                    ><input :id="id" v-model="draft.nickname" class="input input-sm" maxlength="120" /></Field
                ><Field v-slot="{ id }" label="Group" optional
                    ><input :id="id" v-model="draft.category" class="input input-sm" list="groups" maxlength="40" /><datalist id="groups">
                        <option v-for="c in desk.categories" :key="c" :value="c" /></datalist></Field
            ></template>
            <Field v-slot="{ id }" label="Place" :error="errors.destination" hint="Leads and prices are matched by this."
                ><input :id="id" v-model="draft.destination" class="input input-sm" maxlength="120"
            /></Field>
            <Field v-slot="{ id }" label="Usual hotel category"
                ><input :id="id" v-model="draft.hotel_category" class="input input-sm" maxlength="40"
            /></Field>
        </div>
        <p class="hint mt-3">
            Words in double brackets are filled in for each traveller:
            <code
                v-for="blank in Object.values(blanks).slice(0, 7)"
                :key="blank"
                class="mr-1.5 rounded bg-soft px-1.5 py-0.5 text-[11px]"
                >{{ blank }}</code
            >
        </p>
        <p v-for="(error, key) in errors" :key="key" class="error">{{ error }}</p>
    </div>

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_300px]" :class="isDirty && 'pb-20'">
        <Paper :doc="doc" :look="look" :content="editing ? draft.content : null" :busy-photo="busy" @photo="upload" @library="choose" />
        <aside class="flex flex-col gap-4">
            <section class="card">
                <h2 class="h3 mb-2">Length</h2>
                <div v-if="lengths.length" class="flex flex-wrap gap-1.5">
                    <Link
                        v-for="l in lengths"
                        :key="l.id"
                        :href="route('itineraries.templates.edit', l.id)"
                        class="chip"
                        :class="{ on: l.id === template.id }"
                        >{{ l.label }}</Link><button
                        v-if="allowed && !template.is_admin_only"
                        type="button"
                        class="chip"
                        @click="box.length = true"
                    >
                        <Icon name="plus" :size="13" />Add
                    </button>
                </div>
                <p v-else class="text-[13px] font-semibold">{{ nights }} nights / {{ nights + 1 }} days</p>
                <div v-if="editing" class="mt-3 flex gap-2">
                    <button type="button" class="btn btn-ghost btn-sm flex-1" @click="changeDays(draft.content, 1)">
                        <Icon name="plus" :size="14" />Add a day</button
                    ><button
                        type="button"
                        class="btn btn-ghost btn-sm flex-1"
                        :disabled="nights === 0"
                        @click="changeDays(draft.content, -1)"
                    >
                        <Icon name="minus" :size="14" />Remove a day
                    </button>
                </div>
                <p class="hint mt-2">
                    {{
                        price
                            ? `Approved price: ${money(price.price, price.currency)} per person (${price.name}).`
                            : 'No approved price for this length yet. Copies will ask for one.'
                    }}
                    <template v-if="can('settings')"
                        ><Link :href="route('settings.show', { tab: 'pricing' })" class="link">Prices</Link></template
                    >
                </p>
            </section>
            <LookPanel v-model:options="draft.options" :desk="desk" :disabled="!allowed" />
        </aside>
    </div>

    <Transition name="fade"
        ><div v-if="isDirty" class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-card/95 px-4 py-3 shadow-lg backdrop-blur">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center gap-3">
                <p class="mr-auto text-[13px]">
                    <b>You have changes that are not saved.</b
                    ><span v-if="isMaster" class="hint block"
                        >Everyone who uses this master gets them. Itineraries already made stay the same.</span
                    >
                </p>
                <button type="button" class="btn btn-ghost" @click="discard">Drop them</button
                ><button type="button" class="btn btn-solid" :disabled="saving" @click="save()"><Icon name="check" />Save</button>
            </div>
        </div></Transition
    >
    <PhotoLibrary v-model:open="library" :photos="photos" @pick="pick" />
    <StartBox v-model:open="box.start" :plan="plan" />
    <Modal
        v-model:open="box.length"
        title="Add another length"
        sub="The nearest length is copied, so you change days instead of starting from nothing."
        width="420px"
        ><Field v-slot="{ id }" label="Nights"
            ><input :id="id" v-model.number="newNights" type="number" min="0" max="44" class="input" /></Field
        ><template #foot
            ><button type="button" class="btn btn-cta" @click="addLength">Make {{ newNights }}N / {{ newNights + 1 }}D</button></template
        ></Modal
    >
</template>
