<script setup>
import { computed, onMounted, ref } from 'vue';
import LeadRows from '@/components/reports/LeadRows.vue';
import MetricCards from '@/components/reports/MetricCards.vue';
import ReportFilters from '@/components/reports/ReportFilters.vue';
import ReportForm from '@/components/reports/ReportForm.vue';
import DateRange from '@/components/ui/DateRange.vue';
import PageHead from '@/components/ui/PageHead.vue';
import { allows, can, MAKE } from '@/lib/access';
import { plural } from '@/lib/format';
import { scope } from '@/lib/reports';
import { channels } from '@/lib/words';

/** The leads behind one number of a report, or a saved report. */
const props = defineProps({ range: Object, filters: Object, options: Object, saved: Object, metrics: Object, rows: Object });
const report = computed(() => ({ range: props.range, filters: props.filters }));
const editing = ref(false);
const total = computed(() => props.rows.page.total);
const label = (list, value) => props.options[list].find((item) => item.value === value)?.label ?? value;
const about = computed(() => {
    const f = props.filters;
    if (props.saved) return [props.saved.name, props.saved.by ? `Saved by ${props.saved.by}` : 'Saved report'];
    if (f.risk)
        return {
            due: ['Follow-ups due today', 'Contact them before the day ends'],
            overdue: ['Overdue follow-ups', 'The date has already passed'],
            no_response: ['No response', 'Your last message has no answer yet'],
            missed: ['Missed leads', 'Went quiet without an answer'],
        }[f.risk];
    if (f.lost) return [`Lost: ${f.lost}`, 'Leads closed for this reason'];
    if (f.priority)
        return {
            hot: ['Hot leads', 'A quote is out. They need a call today'],
            warm: ['Warm leads', 'They replied, details still open'],
            cold: ['Cold leads', 'Gone quiet or lost'],
            won: ['Converted', 'Leads that became a booking'],
        }[f.priority];
    if (f.stage) return [label('stages', f.stage), 'Leads in this step of the funnel'];
    if (f.team) return [label('team', f.team), 'Everything given to this person'];
    if (f.source) return [`Leads from ${channels[f.source]?.label ?? f.source}`, 'Leads that came in here'];
    if (f.destination) return [f.destination, 'Leads who asked for this place'];

    return ['All leads', 'Every lead in this period'];
});
onMounted(() => (editing.value = Boolean(props.saved?.may_change) && new URLSearchParams(window.location.search).has('edit')));
</script>

<template>
    <PageHead
        :title="about[0]"
        :sub="`${plural(total, 'lead')}. ${about[1]}.`"
        :back="{
            href: saved ? route('reports', { tab: 'custom' }) : route('reports', scope({ range, filters: {} })),
            label: saved ? 'Your reports' : 'Reports',
        }"
    >
        <button
            v-if="allows('reports.advanced') && can('reports', MAKE) && (!saved || saved.may_change)"
            type="button"
            class="btn btn-ghost"
            @click="editing = true"
        >
            <Icon :name="saved ? 'edit' : 'report'" />{{ saved ? 'Change this report' : 'Save as a report' }}
        </button>
    </PageHead>
    <DateRange class="mb-3" :range="range" :options="{ week: 'Week', month: 'Month', last_90: '90 days', year: 'Year', all: 'All time' }" />
    <ReportFilters class="mb-4" :filters="filters" :options="options" search />
    <MetricCards v-if="metrics" class="mb-4" :values="metrics" :show="saved.metrics" :report="report" />
    <LeadRows :rows="rows" :report="report" :columns="saved?.columns" :saved-id="saved?.id" />
    <ReportForm v-model:open="editing" :report="report" :options="options" :saved="saved" :count="total" />
</template>
