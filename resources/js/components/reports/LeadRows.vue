<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import Avatar from '@/components/ui/Avatar.vue';
import Empty from '@/components/ui/Empty.vue';
import Menu from '@/components/ui/Menu.vue';
import Pager from '@/components/ui/Pager.vue';
import { can, CHECK } from '@/lib/access';
import { date, dateTime, money, nights, number, plural } from '@/lib/format';
import { setQuery } from '@/lib/query';
import { columns as names, priorities, scope, sortable, usual } from '@/lib/reports';

/** Leads with what Pipeline, Bookings, Documents and Payments say about each. */
const props = defineProps({
    rows: { type: Object, required: true },
    report: { type: Object, required: true },
    title: { type: String, default: '' },
    columns: { type: Array, default: null },
    savedId: { type: Number, default: null },
});
const shown = computed(() => props.columns ?? usual);
const now = Date.now();
const late = (row) => row.follow_up && new Date(row.follow_up) < now;
const direction = (column) => (props.rows.sort === column ? 'ascending' : props.rows.sort === `-${column}` ? 'descending' : undefined);
const sort = (column) => setQuery({ sort: props.rows.sort === column ? `-${column}` : column });
const file = (format) =>
    route('reports.export', {
        kind: 'leads',
        ...scope(props.report),
        format,
        sort: props.rows.sort,
        ...(props.savedId && { saved: props.savedId }),
    });
const open = (row, event) => can('leads') && !event.target.closest('a,button') && router.visit(route('leads.show', row.id));
</script>

<template>
    <section class="card card-flush">
        <header class="flex flex-wrap items-center gap-3 px-5 py-4">
            <h2 class="h3 mr-auto">{{ title || plural(rows.page.total, 'lead') }}</h2>
            <slot />
            <Menu v-if="rows.page.total && can('reports', CHECK)" width="200px" label="Download">
                <template #trigger="{ toggle, open: isOpen }"
                    ><button type="button" class="btn btn-ghost btn-sm" :aria-expanded="isOpen" @click="toggle">
                        <Icon name="download" :size="15" />Download {{ number(rows.page.total) }}
                    </button></template
                >
                <a class="item" :href="file('xlsx')"><Icon name="table" />Excel</a>
                <a class="item" :href="file('csv')"><Icon name="file-text" />CSV</a>
            </Menu>
        </header>
        <Empty
            v-if="!rows.page.data.length"
            icon="users"
            title="Nothing here"
            text="No lead matches. Clear a filter or pick a longer period."
        />
        <template v-else>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th
                                v-for="column in shown"
                                :key="column"
                                scope="col"
                                :class="column === 'value' && 'right'"
                                :aria-sort="direction(column)"
                            >
                                <button
                                    v-if="sortable.includes(column)"
                                    type="button"
                                    class="inline-flex items-center gap-1 hover:text-ink"
                                    :class="direction(column) && 'text-brand'"
                                    @click="sort(column)"
                                >
                                    {{ names[column]
                                    }}<Icon
                                        :name="
                                            direction(column) === 'ascending'
                                                ? 'chevron-up'
                                                : direction(column)
                                                  ? 'chevron-down'
                                                  : 'selector'
                                        "
                                        :size="13"
                                        :class="!direction(column) && 'opacity-50'"
                                    />
                                </button>
                                <template v-else>{{ names[column] }}</template>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="row in rows.page.data" :key="row.id" :class="can('leads') && 'row-link'" @click="open(row, $event)">
                            <td v-for="column in shown" :key="column" :class="column === 'value' && 'right num font-semibold'">
                                <span v-if="column === 'name'" class="flex items-center gap-2.5">
                                    <Avatar :name="row.name" :size="32" />
                                    <span class="min-w-0"
                                        ><component
                                            :is="can('leads') ? Link : 'span'"
                                            :href="can('leads') ? route('leads.show', row.id) : undefined"
                                            class="font-semibold hover:underline"
                                            >{{ row.name }}</component
                                        ><span class="hint block whitespace-nowrap">{{ row.ref }}</span></span
                                    >
                                </span>
                                <template v-else-if="column === 'destination'"
                                    ><span class="line-clamp-2 min-w-32">{{ row.destination }}</span
                                    ><span v-if="row.nights" class="hint">{{ nights(row.nights) }}</span></template
                                >
                                <span v-else-if="column === 'priority'" class="badge" :class="`tone-${priorities[row.priority].tone}`"
                                    ><Icon :name="priorities[row.priority].icon" :size="12" />{{ priorities[row.priority].label }}</span
                                >
                                <span v-else-if="column === 'status'" class="badge tone-gray whitespace-nowrap">{{ row.status }}</span>
                                <template v-else-if="column === 'booking'"
                                    ><span class="whitespace-nowrap">{{ row.booking }}</span
                                    ><span
                                        v-if="!columns"
                                        class="hint block whitespace-nowrap"
                                        :class="row.payment === 'Overdue' && '!text-red'"
                                        >{{
                                            [
                                                row.payment !== row.booking && row.payment,
                                                row.documents !== null && `papers ${row.documents}%`,
                                            ]
                                                .filter(Boolean)
                                                .join(', ')
                                        }}</span
                                    ></template
                                >
                                <template v-else-if="column === 'documents'">{{
                                    row.documents === null ? '' : `${row.documents}%`
                                }}</template>
                                <span
                                    v-else-if="column === 'payment'"
                                    class="whitespace-nowrap"
                                    :class="row.payment === 'Overdue' && 'font-semibold text-red'"
                                    >{{ row.payment }}</span
                                >
                                <template v-else-if="column === 'value'">{{ row.value ? money(row.value) : '' }}</template>
                                <template v-else-if="column === 'next'"
                                    ><span class="line-clamp-2 min-w-40 text-ink2">{{ row.next }}</span
                                    ><span
                                        v-if="row.follow_up && !shown.includes('follow_up')"
                                        class="hint"
                                        :class="late(row) && '!text-red'"
                                        >{{ late(row) ? 'Overdue since ' : '' }}{{ dateTime(row.follow_up) }}</span
                                    ></template
                                >
                                <span v-else-if="column === 'follow_up'" class="whitespace-nowrap" :class="late(row) && 'text-red'">{{
                                    dateTime(row.follow_up)
                                }}</span>
                                <span v-else-if="column === 'created'" class="whitespace-nowrap">{{ date(row.created) }}</span>
                                <span v-else class="whitespace-nowrap">{{ row[column] }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Pager :page="rows.page" word="leads" />
        </template>
    </section>
</template>
