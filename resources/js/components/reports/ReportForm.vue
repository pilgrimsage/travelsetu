<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { plural } from '@/lib/format';
import { channels } from '@/lib/words';
import { columns, metrics, priorities, risks, scope, usual } from '@/lib/reports';

/** Name a report, pick its numbers and columns. It keeps the filters in use. */
const props = defineProps({
    report: { type: Object, required: true },
    options: { type: Object, required: true },
    saved: { type: Object, default: null },
    count: { type: Number, default: null },
});
const open = defineModel('open', { type: Boolean });
const emit = defineEmits(['saved']);
const form = useForm({ id: null, name: '', metrics: [], columns: [], filters: {} });
watch(open, (isOpen) => {
    if (!isOpen) return;
    form.clearErrors();
    Object.assign(form, {
        id: props.saved?.id ?? null,
        name: props.saved?.name ?? '',
        metrics: [...(props.saved?.metrics ?? ['leads', 'sales', 'revenue', 'conversion'])],
        columns: [...(props.saved?.columns ?? usual)],
        filters: scope(props.report),
    });
});
const flip = (list, key) => (form[list] = form[list].includes(key) ? form[list].filter((k) => k !== key) : [...form[list], key]);
const kept = computed(() => {
    const { filters, range } = props.report;
    const label = (list, value) => props.options[list].find((item) => item.value === value)?.label ?? value;

    return [
        range.label,
        filters.team && label('team', filters.team),
        filters.stage && label('stages', filters.stage),
        filters.priority && priorities[filters.priority].label,
        filters.source && (channels[filters.source]?.label ?? filters.source),
        filters.destination,
        filters.risk && risks[filters.risk].label,
        filters.lost && `Lost: ${filters.lost}`,
        filters.q && `“${filters.q}”`,
    ].filter(Boolean);
});
const save = () =>
    form.post(route('reports.saved.store'), { preserveScroll: true, onSuccess: () => ((open.value = false), emit('saved')) });
</script>

<template>
    <Modal
        v-model:open="open"
        :title="form.id ? 'Change this report' : 'Create a report'"
        sub="Pick what it measures and what it lists."
        width="620px"
    >
        <form id="report-form" class="grid gap-5" @submit.prevent="save">
            <Field v-slot="{ id, invalid }" label="Report name" :error="form.errors.name"
                ><input
                    :id="id"
                    v-model="form.name"
                    class="input"
                    maxlength="80"
                    placeholder="Hot Bhutan leads this month"
                    :aria-invalid="invalid"
            /></Field>
            <fieldset>
                <legend class="label">Numbers on top</legend>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="(metric, key) in metrics"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: form.metrics.includes(key) }"
                        :aria-pressed="form.metrics.includes(key)"
                        @click="flip('metrics', key)"
                    >
                        <Icon :name="form.metrics.includes(key) ? 'check' : 'plus'" :size="13" />{{ metric.label }}
                    </button>
                </div>
                <p v-if="form.errors.metrics" class="error">{{ form.errors.metrics }}</p>
            </fieldset>
            <fieldset>
                <legend class="label">Columns in the list</legend>
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="(name, key) in columns"
                        :key="key"
                        type="button"
                        class="chip"
                        :class="{ on: form.columns.includes(key) }"
                        :aria-pressed="form.columns.includes(key)"
                        @click="flip('columns', key)"
                    >
                        <Icon :name="form.columns.includes(key) ? 'check' : 'plus'" :size="13" />{{ name }}
                    </button>
                </div>
                <p v-if="form.errors.columns" class="error">{{ form.errors.columns }}</p>
            </fieldset>
            <div class="panel">
                <p class="mb-2 text-[13px] font-semibold">It remembers these filters</p>
                <div class="flex flex-wrap gap-1.5">
                    <span v-for="bit in kept" :key="bit" class="badge tone-green">{{ bit }}</span>
                </div>
                <p class="hint mt-2">
                    <template v-if="count !== null">{{ plural(count, 'lead') }} {{ count === 1 ? 'matches' : 'match' }} now. </template>For
                    another set, close this, change the filters on the page and open it again. A period like “30 days” moves along with the
                    calendar.
                </p>
            </div>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button
                type="submit"
                form="report-form"
                class="btn btn-cta"
                :disabled="form.processing || !form.name.trim() || !form.metrics.length || !form.columns.length"
            >
                <Icon name="check" />{{ form.id ? 'Save changes' : 'Create report' }}
            </button></template
        >
    </Modal>
</template>
