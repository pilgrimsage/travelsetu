<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import Empty from '@/components/ui/Empty.vue';
import Menu from '@/components/ui/Menu.vue';
import ReportForm from '@/components/reports/ReportForm.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { ago, plural } from '@/lib/format';
import { priorities, risks } from '@/lib/reports';
import { channels } from '@/lib/words';

/** Reports people named and keep coming back to. The whole team can open them. */
const props = defineProps({
    saved: { type: Array, required: true },
    report: { type: Object, required: true },
    options: { type: Object, required: true },
    count: { type: Number, default: 0 },
});
const creating = ref(false);
const bits = ({ filters, period }) =>
    [
        period,
        filters.team && props.options.team.find((p) => p.value === filters.team)?.label,
        filters.stage && props.options.stages.find((s) => s.value === filters.stage)?.label,
        filters.priority && priorities[filters.priority].label,
        filters.source && channels[filters.source]?.label,
        filters.destination,
        filters.risk && risks[filters.risk].label,
        filters.lost && `Lost: ${filters.lost}`,
        filters.q && `“${filters.q}”`,
    ].filter(Boolean);
const page = (r) => route('reports.leads', { ...r.filters, saved: r.id });
const file = (r, format) => route('reports.export', { kind: 'custom', saved: r.id, format });
async function forget(r) {
    if (
        await ask(`Delete “${r.name}”?`, {
            text: 'Your leads stay as they are. Only this saved report goes away.',
            action: 'Delete',
            danger: true,
        })
    ) {
        router.delete(route('reports.saved.destroy', r.id), { preserveScroll: true });
    }
}
</script>

<template>
    <section class="card">
        <header class="mb-2 flex flex-wrap items-start gap-3">
            <div class="min-w-60 flex-1">
                <h2 class="h3">Your reports</h2>
                <p class="hint">
                    Set the filters above, then create a report. Pick its numbers and columns, and open or download it any time.
                </p>
            </div>
            <button v-if="can('reports', MAKE)" type="button" class="btn btn-cta" @click="creating = true">
                <Icon name="plus" />Create a report
            </button>
        </header>
        <Empty
            v-if="!saved.length"
            small
            icon="report"
            title="No saved report yet"
            text="Hot leads of one person, lost leads by reason, last month in Bhutan: save the view you check often."
        />
        <ul v-else class="rows">
            <li v-for="r in saved" :key="r.id" class="flex-wrap">
                <span class="tone-purple flex size-10 shrink-0 items-center justify-center rounded-xl"><Icon name="report" /></span>
                <div class="min-w-52 flex-1">
                    <Link :href="page(r)" class="text-[14px] font-semibold hover:underline">{{ r.name }}</Link>
                    <p class="hint">{{ bits(r).join(', ') }}</p>
                    <p class="hint">{{ r.by ? `By ${r.by}, changed` : 'Changed' }} {{ ago(r.updated_at) }}</p>
                </div>
                <span class="badge tone-gray num">{{ plural(r.count, 'lead') }}</span>
                <Link :href="page(r)" class="btn btn-ghost btn-sm">Open</Link>
                <Menu v-if="r.may_change || can('reports', CHECK)" width="200px" :label="`More for ${r.name}`">
                    <template v-if="can('reports', CHECK)">
                        <a class="item" :href="file(r, 'xlsx')"><Icon name="table" />Download Excel</a>
                        <a class="item" :href="file(r, 'csv')"><Icon name="file-text" />Download CSV</a>
                    </template>
                    <Link v-if="r.may_change" class="item" :href="`${page(r)}&edit=1`"><Icon name="edit" />Change</Link>
                    <button v-if="r.may_change" type="button" class="item text-red" @click="forget(r)"><Icon name="trash" />Delete</button>
                </Menu>
            </li>
        </ul>
        <ReportForm v-model:open="creating" :report="report" :options="options" :count="count" />
    </section>
</template>
