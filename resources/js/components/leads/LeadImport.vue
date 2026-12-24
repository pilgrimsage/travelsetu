<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import FileButton from '@/components/ui/FileButton.vue';
import Modal from '@/components/ui/Modal.vue';
import { plural, shortDate } from '@/lib/format';
import { postForm } from '@/lib/http';

defineProps({ agents: { type: Array, required: true } });
const open = defineModel('open', { type: Boolean, default: false });
const text = ref('');
const result = ref(null);
const problem = ref('');
const busy = ref(false);
const form = useForm({ rows: [], assigned_to: '', skip_duplicates: true });

const good = computed(() => result.value?.rows.filter((row) => row.data.name) ?? []);
const doubles = computed(() => good.value.filter((row) => row.duplicate).length);
const toAdd = computed(() => good.value.length - (form.skip_duplicates ? doubles.value : 0));

watch(open, (isOpen) => {
    if (!isOpen) return;
    result.value = null;
    problem.value = '';
    text.value = '';
    form.reset();
});
async function read(fields) {
    busy.value = true;
    problem.value = '';
    try {
        result.value = await postForm(route('leads.import.preview'), fields);
    } catch (error) {
        problem.value = error.message;
    }
    busy.value = false;
}
function save() {
    form.transform((data) => ({ ...data, assigned_to: data.assigned_to || null, rows: good.value.map((row) => row.data) })).post(
        route('leads.import'),
        {
            preserveScroll: true,
            onSuccess: () => (open.value = false),
            onError: (errors) => (problem.value = Object.values(errors)[0]),
        },
    );
}
</script>

<template>
    <Modal v-model:open="open" title="Import leads" sub="From Excel, a CSV file, or rows you copy from a sheet." width="860px">
        <div v-if="!result" class="flex flex-col gap-4">
            <div class="panel flex flex-col items-center gap-3 !py-7 text-center">
                <span class="flex size-11 items-center justify-center rounded-2xl bg-card text-brand"
                    ><Icon name="upload" :size="21"
                /></span>
                <p class="text-[13.5px]">Choose a CSV or Excel file. The first row can hold your own headings.</p>
                <div class="flex flex-wrap justify-center gap-2">
                    <FileButton
                        accept=".csv,.txt,.xlsx,.xls"
                        :max-mb="5"
                        class="btn btn-solid"
                        :disabled="busy"
                        @pick="(file) => read({ file })"
                        ><Icon name="file" :size="16" />{{ busy ? 'Reading…' : 'Choose a file' }}</FileButton
                    >
                    <a :href="route('leads.import.sample')" class="btn btn-ghost"><Icon name="download" :size="16" />Sample file</a>
                </div>
            </div>
            <Field v-slot="{ id }" label="Or paste rows">
                <textarea
                    :id="id"
                    v-model="text"
                    class="input font-mono text-[12.5px]"
                    rows="5"
                    placeholder="Name, channel, destination, travel date, people, phone, email, budget per person, notes"
                />
            </Field>
        </div>
        <div v-else>
            <p class="mb-3 text-[13.5px]">
                <b>{{ plural(good.length, 'row') }}</b> can be added.<span v-if="doubles">
                    {{ plural(doubles, 'row') }} {{ doubles === 1 ? 'is' : 'are' }} already in your book.</span
                >
            </p>
            <div class="table-wrap max-h-[46vh] overflow-y-auto rounded-2xl ring-1 ring-line">
                <table class="table">
                    <thead class="sticky top-0">
                        <tr>
                            <th scope="col">Line</th>
                            <th scope="col">Name</th>
                            <th scope="col">Contact</th>
                            <th scope="col">Trip</th>
                            <th scope="col">Check</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in result.rows.slice(0, 200)"
                            :key="row.line"
                            :class="(!row.data.name || (row.duplicate && form.skip_duplicates)) && 'opacity-55'"
                        >
                            <td>{{ row.line }}</td>
                            <td class="font-medium">{{ row.data.name || 'No name' }}</td>
                            <td>{{ [row.data.phone, row.data.email].filter(Boolean).join(', ') }}</td>
                            <td>
                                {{
                                    [
                                        row.data.destination,
                                        shortDate(row.data.travel_date),
                                        row.data.adults && plural(row.data.adults, 'adult'),
                                    ]
                                        .filter(Boolean)
                                        .join(', ')
                                }}
                            </td>
                            <td>
                                <span v-if="row.duplicate" class="badge tone-amber">Same as {{ row.duplicate.ref }}</span>
                                <span v-for="p in row.problems" :key="p" class="badge tone-red mr-1">{{ p }}</span>
                                <span v-if="!row.duplicate && !row.problems.length" class="badge tone-green">Fine</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p v-if="result.rows.length > 200" class="hint mt-2">
                Showing the first 200 of {{ result.rows.length }} rows. All of them will be added.
            </p>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <Field v-slot="{ id }" label="Give them to">
                    <select :id="id" v-model="form.assigned_to" class="input">
                        <option value="">Use the routing rule</option>
                        <option v-for="a in agents" :key="a.id" :value="a.id">{{ a.name }}</option>
                    </select>
                </Field>
                <label class="flex items-center gap-2.5 self-end pb-2.5 text-[13px]"
                    ><input v-model="form.skip_duplicates" type="checkbox" class="check" />Leave out people who are already here</label
                >
            </div>
        </div>
        <p v-if="problem" class="error mt-3" role="alert">{{ problem }}</p>
        <template #foot>
            <button v-if="result" type="button" class="btn btn-ghost mr-auto" @click="result = null">Back</button>
            <button type="button" class="btn btn-ghost" @click="open = false">Cancel</button>
            <button v-if="!result" type="button" class="btn btn-cta" :disabled="busy || !text.trim()" @click="read({ text })">
                Check the rows
            </button>
            <button v-else type="button" class="btn btn-cta" :disabled="form.processing || !toAdd" @click="save">
                Add {{ plural(toAdd, 'lead') }}
            </button>
        </template>
    </Modal>
</template>
