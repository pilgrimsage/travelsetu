<script setup>
import { computed } from 'vue';
import FileButton from '@/components/ui/FileButton.vue';
import EditList from './EditList.vue';
import EditText from './EditText.vue';

/** The itinerary itself. With `content` it can be typed into, without it it is what the traveller sees. */
const props = defineProps({
    doc: { type: Object, required: true },
    look: { type: Object, required: true },
    content: { type: Object, default: null },
    busyPhoto: { type: [String, Number], default: null },
});
const emit = defineEmits(['photo', 'library', 'price']);
const editing = computed(() => props.content !== null);
const noPhotos = computed(() => ['compact', 'minimal'].includes(props.doc.design));
const showDayPhoto = (day) => !noPhotos.value && (day.photo || editing.value);
const columns = computed(() => props.doc.hotels.columns);
const hotels = computed(() => props.content?.hotels ?? []);
const facts = computed(() => props.doc.overview.filter((row) => row.value));
const footer = computed(() =>
    [props.doc.agency.name, props.doc.agency.address, props.doc.agency.phone, props.doc.agency.email, props.doc.agency.website]
        .filter(Boolean)
        .join(', '),
);

function addDay(at) {
    props.content.days.splice(at, 0, { title: '', drive: '', photo: null, lines: [''] });
}
function moveDay(i, step) {
    const [day] = props.content.days.splice(i, 1);
    props.content.days.splice(i + step, 0, day);
}
const addTown = () =>
    hotels.value.push({
        town: '',
        nights: 1,
        options: Object.fromEntries((columns.value.length ? columns.value : ['3 Star']).map((name) => [name, ''])),
    });
function renameColumn(from, to) {
    if (!to || to === from || columns.value.includes(to)) return;
    hotels.value.forEach(
        (hotel) =>
            (hotel.options = Object.fromEntries(
                Object.entries(hotel.options ?? {}).map(([key, value]) => [key === from ? to : key, value]),
            )),
    );
}
const addColumn = () => hotels.value.forEach((hotel) => (hotel.options = { ...hotel.options, [`Option ${columns.value.length + 1}`]: '' }));
const dropColumn = (name) =>
    hotels.value.forEach((hotel) => (hotel.options = Object.fromEntries(Object.entries(hotel.options).filter(([key]) => key !== name))));
</script>

<template>
    <article class="paper" :class="`paper-${doc.design}`" :style="{ '--from': look.from, '--to': look.to }">
        <header class="paper-cover" :class="{ 'has-photo': doc.cover && !noPhotos }">
            <img v-if="doc.cover && !noPhotos" :src="doc.cover" alt="" />
            <div>
                <p class="paper-label !text-current opacity-80">{{ doc.agency.name }}</p>
                <EditText
                    v-if="editing"
                    v-model="content.title"
                    tag="h1"
                    label="Title"
                    placeholder="Give this trip a title"
                    class="my-1.5"
                />
                <h1 v-else class="my-1.5">{{ doc.title }}</h1>
                <p class="text-[14px]">
                    {{ doc.duration
                    }}<template v-if="editing">. <EditText v-model="content.route" label="Route" placeholder="Towns on the way" /></template
                    ><template v-else-if="doc.route">. {{ doc.route }}</template>
                </p>
                <dl class="mt-4 flex flex-wrap gap-x-8 gap-y-2 text-[13.5px]" :class="doc.design === 'luxury' && 'justify-center'">
                    <div v-if="doc.prepared_for">
                        <dt class="paper-label !text-current opacity-75">Prepared for</dt>
                        <dd class="font-medium">{{ doc.prepared_for }}</dd>
                    </div>
                    <div v-if="doc.travel_date">
                        <dt class="paper-label !text-current opacity-75">Travel date</dt>
                        <dd class="font-medium">{{ doc.travel_date }}</dd>
                    </div>
                    <div v-if="doc.people">
                        <dt class="paper-label !text-current opacity-75">Travellers</dt>
                        <dd class="font-medium">{{ doc.people }}</dd>
                    </div>
                </dl>
                <div v-if="editing && !noPhotos" class="mt-4 flex flex-wrap gap-2">
                    <FileButton
                        accept="image/jpeg,image/png,image/webp"
                        class="btn btn-sm bg-white text-[#0e1a15]"
                        :disabled="busyPhoto !== null"
                        @pick="(file) => emit('photo', 'cover', file)"
                        ><Icon name="photo" :size="14" />{{
                            busyPhoto === 'cover' ? 'Uploading…' : doc.cover ? 'Change the cover photo' : 'Add a cover photo'
                        }}</FileButton
                    ><button type="button" class="btn btn-sm bg-white/20 text-white" @click="emit('library', 'cover')">
                        Choose from your photos</button
                    ><button v-if="doc.cover" type="button" class="btn btn-sm bg-white/20 text-white" @click="content.cover = null">
                        Remove
                    </button>
                </div>
            </div>
        </header>

        <section v-if="doc.about || (editing && doc.design === 'brochure')" class="paper-part !border-t-0">
            <h2>About us</h2>
            <EditText v-if="editing" v-model="content.about" tag="p" label="About us" placeholder="A few lines about your agency" />
            <p v-else>{{ doc.about }}</p>
        </section>
        <section v-if="doc.highlights.length || (editing && doc.design === 'brochure')" class="paper-part">
            <h2>Trip highlights</h2>
            <div class="grid gap-3 sm:grid-cols-2">
                <template v-if="editing"
                    ><div v-for="(row, i) in content.highlights" :key="i" class="relative rounded-xl bg-[var(--soft)] p-3.5 pr-8">
                        <EditText v-model="row.title" tag="p" class="font-semibold" label="Highlight" placeholder="Highlight" /><EditText
                            v-model="row.text"
                            tag="p"
                            label="About this highlight"
                            placeholder="One or two lines"
                        /><button
                            type="button"
                            class="absolute top-2 right-2 text-mut hover:text-red"
                            aria-label="Remove this highlight"
                            @click="content.highlights.splice(i, 1)"
                        >
                            <Icon name="x" :size="14" />
                        </button></div
                ></template>
                <template v-else
                    ><div v-for="row in doc.highlights" :key="row.title" class="rounded-xl bg-[var(--soft)] p-3.5">
                        <p class="font-semibold">{{ row.title }}</p>
                        <p class="text-ink2">{{ row.text }}</p>
                    </div></template
                >
            </div>
            <button
                v-if="editing"
                type="button"
                class="link mt-2 inline-flex items-center gap-1 text-[12px]"
                @click="content.highlights.push({ title: '', text: '' })"
            >
                <Icon name="plus" :size="13" />Add a highlight
            </button>
        </section>

        <section v-if="doc.sections.overview" class="paper-part !border-t-0">
            <h2>Trip overview</h2>
            <dl class="grid grid-cols-2 gap-x-5 gap-y-3 sm:grid-cols-3">
                <div v-for="row in facts" :key="row.label" class="min-w-0">
                    <dt class="paper-label">{{ row.label }}</dt>
                    <dd class="font-semibold break-words">{{ row.value }}</dd>
                </div>
            </dl>
        </section>

        <section v-if="doc.sections.days" class="paper-part">
            <h2>Day by day</h2>
            <template v-if="editing">
                <div v-for="(day, i) in content.days" :key="i" class="paper-day group/day" :class="{ 'with-photo': !noPhotos }">
                    <div v-if="!noPhotos" class="paper-photo" :class="{ 'is-empty': !doc.days[i]?.photo }">
                        <img v-if="doc.days[i]?.photo" :src="doc.days[i].photo" alt="" />
                        <div class="relative z-1 flex flex-wrap justify-center gap-1 p-2">
                            <FileButton
                                accept="image/jpeg,image/png,image/webp"
                                class="btn btn-sm bg-white shadow-sm"
                                :disabled="busyPhoto !== null"
                                @pick="(file) => emit('photo', i, file)"
                                ><Icon name="photo" :size="14" />{{
                                    busyPhoto === i ? 'Uploading…' : day.photo ? 'Change' : 'Add a photo'
                                }}</FileButton
                            ><button type="button" class="btn btn-sm bg-white shadow-sm" @click="emit('library', i)">Yours</button
                            ><button
                                v-if="day.photo"
                                type="button"
                                class="btn btn-sm bg-white text-red shadow-sm"
                                :aria-label="`Remove the photo of day ${i + 1}`"
                                @click="day.photo = null"
                            >
                                <Icon name="trash" :size="14" />
                            </button>
                        </div>
                    </div>
                    <div class="min-w-0">
                        <p class="flex items-center gap-1 font-semibold text-[var(--accent)]">
                            <span class="mr-auto text-[11.5px]">Day {{ i + 1 }}</span
                            ><button
                                type="button"
                                class="p-1 text-mut hover:text-brand disabled:opacity-30"
                                :disabled="i === 0"
                                :aria-label="`Move day ${i + 1} up`"
                                @click="moveDay(i, -1)"
                            >
                                <Icon name="arrow-up" :size="14" /></button
                            ><button
                                type="button"
                                class="p-1 text-mut hover:text-brand disabled:opacity-30"
                                :disabled="i === content.days.length - 1"
                                :aria-label="`Move day ${i + 1} down`"
                                @click="moveDay(i, 1)"
                            >
                                <Icon name="arrow-down" :size="14" /></button
                            ><button
                                type="button"
                                class="p-1 text-mut hover:text-red disabled:opacity-30"
                                :disabled="content.days.length === 1"
                                :aria-label="`Remove day ${i + 1}`"
                                @click="content.days.splice(i, 1)"
                            >
                                <Icon name="trash" :size="14" />
                            </button>
                        </p>
                        <EditText
                            v-model="day.title"
                            tag="h3"
                            class="font-semibold"
                            :label="`Title of day ${i + 1}`"
                            placeholder="Where to where"
                        />
                        <EditText
                            v-model="day.drive"
                            tag="p"
                            class="mt-1 text-[12.5px] text-ink3"
                            :label="`Drive on day ${i + 1}`"
                            placeholder="Drive, such as 170 km, 5 to 6 hours"
                        />
                        <EditList v-model="day.lines" class="mt-2" :label="`Day ${i + 1}, line`" placeholder="Morning: what happens" />
                        <button
                            type="button"
                            class="link mt-3 inline-flex items-center gap-1 text-[12px] opacity-60 group-hover/day:opacity-100"
                            @click="addDay(i + 1)"
                        >
                            <Icon name="calendar-plus" :size="13" />Add a day after this one
                        </button>
                    </div>
                </div>
            </template>
            <template v-else>
                <div v-for="day in doc.days" :key="day.number" class="paper-day" :class="{ 'with-photo': showDayPhoto(day) }">
                    <div v-if="showDayPhoto(day)" class="paper-photo"><img :src="day.photo" alt="" loading="lazy" /></div>
                    <div class="min-w-0">
                        <p class="text-[11.5px] font-semibold text-[var(--accent)]">Day {{ day.number }}</p>
                        <h3 class="font-semibold">{{ day.title }}</h3>
                        <p v-if="day.drive" class="text-[12.5px] text-ink3">{{ day.drive }}</p>
                        <ul class="paper-list mt-2">
                            <li v-for="(row, i) in day.lines.filter((l) => !l.is_tip)" :key="i">
                                <b v-if="row.label">{{ row.label }}: </b>{{ row.text }}
                            </li>
                        </ul>
                        <p v-for="(row, i) in day.lines.filter((l) => l.is_tip)" :key="`t${i}`" class="paper-tip">
                            <b>{{ row.label }}: </b>{{ row.text }}
                        </p>
                    </div>
                </div>
            </template>
        </section>

        <section v-if="doc.sections.hotels && (doc.hotels.rows.length || editing)" class="paper-part">
            <h2>Where you stay</h2>
            <div class="scroll-thin overflow-x-auto">
                <table v-if="editing && hotels.length">
                    <thead>
                        <tr>
                            <th>Destination</th>
                            <th>Nights</th>
                            <th v-for="name in columns" :key="name">
                                <span class="flex items-center gap-1"
                                    ><input
                                        :value="name"
                                        class="w-28 rounded bg-transparent px-1 font-semibold outline-1 outline-[rgb(29_158_117/0.45)] outline-dashed"
                                        :aria-label="`Name of ${name}`"
                                        @change="renameColumn(name, $event.target.value.trim())" /><button
                                        v-if="columns.length > 1"
                                        type="button"
                                        class="text-mut hover:text-red"
                                        :aria-label="`Remove ${name}`"
                                        @click="dropColumn(name)"
                                    >
                                        <Icon name="x" :size="13" /></button
                                ></span>
                            </th>
                            <th>
                                <button type="button" class="link" aria-label="Add a hotel category" @click="addColumn">
                                    <Icon name="plus" :size="14" />
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(hotel, i) in hotels" :key="i">
                            <td><EditText v-model="hotel.town" class="block font-semibold" label="Town" placeholder="Town" /></td>
                            <td>
                                <input
                                    v-model.number="hotel.nights"
                                    type="number"
                                    min="0"
                                    max="60"
                                    class="w-14 rounded bg-transparent px-1 outline-1 outline-[rgb(29_158_117/0.45)] outline-dashed"
                                    aria-label="Nights"
                                />
                            </td>
                            <td v-for="name in columns" :key="name">
                                <EditText
                                    v-model="hotel.options[name]"
                                    class="block"
                                    :label="`${name} in ${hotel.town}`"
                                    placeholder="Hotel name"
                                />
                            </td>
                            <td>
                                <button
                                    type="button"
                                    class="text-mut hover:text-red"
                                    aria-label="Remove this town"
                                    @click="hotels.splice(i, 1)"
                                >
                                    <Icon name="trash" :size="14" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <table v-else-if="!editing">
                    <thead>
                        <tr>
                            <th>Destination</th>
                            <th>Nights</th>
                            <th v-for="name in columns" :key="name">{{ name }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in doc.hotels.rows" :key="row.town">
                            <td class="font-semibold">{{ row.town }}</td>
                            <td class="num">{{ row.nights }}</td>
                            <td v-for="(cell, i) in row.cells" :key="i">{{ cell }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <button v-if="editing" type="button" class="link mt-2 inline-flex items-center gap-1 text-[12px]" @click="addTown">
                <Icon name="plus" :size="13" />Add a town
            </button>
            <p class="mt-2 text-[12px] text-ink3">You will stay in these or similar hotels.</p>
        </section>

        <section v-if="doc.sections.included" class="paper-part grid gap-6 sm:grid-cols-2">
            <div>
                <h2 class="mb-3 font-serif text-[22px]">What is included</h2>
                <EditList v-if="editing" v-model="content.included" label="Included" />
                <ul v-else class="paper-list">
                    <li v-for="(row, i) in doc.included" :key="i">{{ row }}</li>
                </ul>
            </div>
            <div v-if="editing || doc.excluded.length">
                <h2 class="mb-3 font-serif text-[22px]">What is not included</h2>
                <template v-if="editing">
                    <EditList v-model="content.excluded" label="Not included" />
                    <p v-if="doc.tcs" class="mt-2 text-[12px] text-ink3">Added by itself: {{ doc.tcs }}</p>
                </template>
                <ul v-else class="paper-list">
                    <li v-for="(row, i) in doc.excluded" :key="i">{{ row }}</li>
                </ul>
            </div>
        </section>

        <section v-if="doc.sections.price" class="paper-part">
            <h2>Your package</h2>
            <div class="flex flex-wrap items-end gap-x-10 gap-y-3 rounded-2xl bg-[var(--soft)] px-5 py-4">
                <div>
                    <p class="paper-label">Per person</p>
                    <p class="num text-[24px] font-semibold text-[var(--to)]">{{ doc.price.per_person }}</p>
                    <p v-if="doc.price.was" class="text-[12.5px] text-ink3">
                        was <s>{{ doc.price.was }}</s>
                    </p>
                </div>
                <div v-if="doc.price.total">
                    <p class="paper-label">Total for {{ doc.price.people }}</p>
                    <p class="num text-[24px] font-semibold text-[var(--to)]">{{ doc.price.total }}</p>
                    <p v-if="doc.price.saving" class="text-[12.5px] font-medium text-[#0f5140]">You save {{ doc.price.saving }}</p>
                </div>
                <button v-if="editing" type="button" class="btn btn-sm ml-auto bg-white shadow-sm" @click="emit('price')">
                    <Icon name="currency-rupee" :size="14" />Change the price
                </button>
            </div>
            <p v-if="doc.footer.text || doc.price.valid_until" class="mt-2 text-[12px] text-ink3">
                {{ doc.footer.text
                }}<template v-if="doc.price.valid_until"> This price is valid until {{ doc.price.valid_until }}.</template>
            </p>
        </section>

        <section v-if="doc.sections.notes && (doc.notes.length || editing)" class="paper-part">
            <h2>Important notes</h2>
            <EditList v-if="editing" v-model="content.notes" label="Note" add="Add a note" />
            <ul v-else class="paper-list">
                <li v-for="(row, i) in doc.notes" :key="i">{{ row }}</li>
            </ul>
        </section>

        <footer class="paper-part text-center">
            <EditText
                v-if="editing"
                v-model="content.closing"
                tag="p"
                class="font-serif text-[22px]"
                label="Closing line"
                placeholder="Thank you for planning your trip with us."
            />
            <p v-else class="font-serif text-[22px]">{{ doc.closing }}</p>
            <p class="mt-1 text-[12px] text-ink3">
                {{ footer }}<template v-if="doc.agency.gstin">, GSTIN {{ doc.agency.gstin }}</template>
            </p>
        </footer>
    </article>
</template>
