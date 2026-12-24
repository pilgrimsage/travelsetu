<script setup>
import { router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import RightsGrid from '@/components/settings/RightsGrid.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Badge from '@/components/ui/Badge.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import PageHead from '@/components/ui/PageHead.vue';
import Stat from '@/components/ui/Stat.vue';
import StatusBadge from '@/components/ui/StatusBadge.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { can, CHECK } from '@/lib/access';
import { rightsText } from '@/lib/connections';
import { ago, date, dateTime, minutes, money, plural } from '@/lib/format';

const props = defineProps({
    member: Object,
    numbers: Object,
    open_leads: Array,
    activity: Array,
    roles: Array,
    pages: Array,
    levels: Array,
    colleagues: Array,
});
const me = computed(() => usePage().props.auth);
const manages = computed(() => can('settings', CHECK) && (!props.member.is_owner || me.value.isOwner));
const most = computed(() => (me.value.isOwner ? {} : me.value.rights));
const tab = ref('overview');
const tabs = computed(() => ({
    overview: ['Overview', 'chart-bar'],
    access: ['Access', 'lock'],
    ...(props.activity ? { activity: ['Activity', 'clock'] } : {}),
}));
const roleOptions = computed(() =>
    props.roles.filter(
        (role) =>
            role.id === props.member.role.id ||
            me.value.isOwner ||
            (!role.is_owner && Object.entries(role.rights).every(([page, level]) => level <= (me.value.rights[page] ?? 0))),
    ),
);

const access = useForm({ role_id: props.member.role.id, rights: props.member.own_rights ? { ...props.member.rights } : null });
const role = computed(() => props.roles.find((r) => r.id === access.role_id));
const shown = computed({ get: () => access.rights ?? role.value.rights, set: (value) => (access.rights = value) });
const pickRole = () => (access.rights = null);
const saveAccess = () =>
    access.patch(route('settings.team.update', props.member.id), { preserveScroll: true, onSuccess: () => access.defaults() });

const editing = ref(false);
const details = useForm({ name: '', phone: '', speciality: '', takes_leads: true });
function edit() {
    details.defaults({
        name: props.member.name,
        phone: props.member.phone ?? '',
        speciality: props.member.speciality ?? '',
        takes_leads: props.member.takes_leads,
    });
    details.reset();
    details.clearErrors();
    editing.value = true;
}
const saveDetails = () =>
    details.patch(route('settings.team.update', props.member.id), { preserveScroll: true, onSuccess: () => (editing.value = false) });

const leaving = ref(false);
const heir = ref('');
const remove = () => router.delete(route('settings.team.remove', props.member.id), { data: { heir: heir.value || null } });
</script>

<template>
    <PageHead :title="member.name" :back="{ href: route('settings.show', 'team'), label: 'Team' }">
        <template #sub
            ><Badge :tone="member.is_owner ? 'green' : 'gray'">{{ member.role.name }}</Badge>
            <span v-if="!member.is_active" class="badge tone-red ml-1.5">No longer in the team</span></template
        >
        <template v-if="manages && member.is_active"
            ><button type="button" class="btn btn-ghost" @click="edit"><Icon name="pencil" :size="16" />Edit</button
            ><button v-if="!member.is_me" type="button" class="btn btn-ghost" @click="((heir = ''), (leaving = true))">
                <Icon name="trash" :size="16" />Remove
            </button></template
        >
    </PageHead>

    <section class="card mb-3 flex flex-wrap items-center gap-4">
        <Avatar :name="member.name" :photo="member.photo" :size="58" />
        <dl class="flex min-w-0 flex-1 flex-wrap gap-x-8 gap-y-2 text-[13px]">
            <div
                v-for="[label, value] in [
                    ['Email', member.email],
                    ['Phone', member.phone],
                    ['Knows best', member.speciality],
                    ['Joined', date(member.joined_at)],
                    ['Last seen', member.last_seen_at ? ago(member.last_seen_at) : 'Never'],
                ]"
                v-show="value"
                :key="label"
                class="min-w-0"
            >
                <dt class="hint">{{ label }}</dt>
                <dd class="truncate font-medium">{{ value }}</dd>
            </div>
        </dl>
    </section>
    <nav class="card card-sm mb-3 flex gap-1 !p-1.5" aria-label="Team member">
        <button
            v-for="([label, icon], key) in tabs"
            :key="key"
            type="button"
            class="tab-pill"
            :class="{ on: tab === key }"
            :aria-current="tab === key ? 'page' : undefined"
            @click="tab = key"
        >
            <Icon :name="icon" :size="15" />{{ label }}
        </button>
    </nav>

    <template v-if="tab === 'overview'">
        <div class="mb-3 grid grid-cols-2 gap-3 lg:grid-cols-5">
            <Stat label="Leads" :value="numbers.handled" :text="`${numbers.open} still open`" icon="user-plus" />
            <Stat
                label="Booked"
                :value="numbers.won"
                :text="numbers.win_rate === null ? 'No leads yet' : `${numbers.win_rate}% of their leads`"
                icon="circle-check"
            />
            <Stat label="Messages sent" :value="numbers.messages" text="On all channels" icon="message" tone="blue" />
            <Stat
                label="First reply"
                :value="numbers.reply_minutes === null ? 'None yet' : minutes(numbers.reply_minutes)"
                text="On average"
                icon="clock"
                tone="amber"
            />
            <Stat
                label="Trips sold"
                :value="money(numbers.booked)"
                :text="plural(numbers.bookings, 'trip')"
                icon="coin"
                class="max-lg:col-span-2"
            />
        </div>
        <section class="card card-flush">
            <h2 class="h3 p-4 pb-3 sm:px-5">Open leads</h2>
            <div v-if="open_leads.length" class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th class="max-sm:hidden">Destination</th>
                            <th>Status</th>
                            <th class="max-sm:hidden">Next step</th>
                            <th class="right">Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="lead in open_leads"
                            :key="lead.id"
                            class="row-link"
                            @click="can('leads') && router.visit(route('leads.show', lead.id))"
                        >
                            <td>
                                <b class="font-semibold">{{ lead.name }}</b><span class="hint block sm:hidden">{{ lead.destination }}</span>
                            </td>
                            <td class="max-sm:hidden">{{ lead.destination }}</td>
                            <td><StatusBadge :value="lead.status" /></td>
                            <td class="text-ink3 max-sm:hidden">{{ lead.next }}</td>
                            <td class="right num">{{ lead.value ? money(lead.value) : '' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <Empty v-else small icon="user-check" title="No open leads" />
        </section>
    </template>

    <form v-else-if="tab === 'access'" class="card" @submit.prevent="saveAccess">
        <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
            <Field v-slot="{ id }" label="Role" class="w-full sm:w-72" :error="access.errors.role_id"
                ><select :id="id" v-model="access.role_id" class="input" :disabled="!manages || member.is_me" @change="pickRole">
                    <option v-for="item in roleOptions" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select></Field
            >
            <div class="flex flex-wrap items-center gap-2">
                <span class="hint">{{
                    role.is_owner ? 'The owner can always do everything' : access.rights ? 'Rights of their own' : 'Follows the role'
                }}</span><button v-if="access.rights && manages" type="button" class="btn btn-ghost btn-sm" @click="access.rights = null">
                    Follow the role again
                </button>
            </div>
        </div>
        <p v-if="access.errors.rights" class="error mb-3">{{ access.errors.rights }}</p>
        <RightsGrid v-model="shown" :disabled="!manages || role.is_owner || member.is_me" :most="most" />
        <div v-if="manages && !member.is_me" class="mt-3 flex items-center gap-2 border-t border-line pt-4">
            <button class="btn btn-solid btn-sm" :disabled="!access.isDirty || access.processing">Save access</button
            ><button v-if="access.isDirty" type="button" class="btn btn-ghost btn-sm" @click="access.reset()">Undo</button
            ><span class="hint">{{ rightsText(shown) }}</span>
        </div>
        <p v-else-if="member.is_me" class="hint mt-3 border-t border-line pt-3">You can't change your own rights.</p>
    </form>

    <section v-else class="card">
        <p class="hint mb-2 flex items-center gap-1.5"><Icon name="lock" :size="14" />Only the owner sees this.</p>
        <ul v-if="activity.length" class="rows text-[13px]">
            <li v-for="item in activity" :key="item.id" class="gap-4">
                <span class="min-w-0">{{ item.text }}</span><span class="hint shrink-0">{{ dateTime(item.at) }}</span>
            </li>
        </ul>
        <Empty v-else small icon="clock" title="Nothing yet" />
    </section>

    <Modal v-model:open="editing" :title="`Edit ${member.name}`">
        <form id="member-form" class="flex flex-col gap-4" @submit.prevent="saveDetails">
            <Field v-slot="{ id }" label="Name" :error="details.errors.name"
                ><input :id="id" v-model="details.name" class="input" maxlength="120" /></Field
            ><Field v-slot="{ id }" label="Phone" optional :error="details.errors.phone"
                ><input :id="id" v-model="details.phone" class="input" maxlength="32" /></Field
            ><Field v-slot="{ id }" label="Knows best" optional :error="details.errors.speciality" hint="For example: Bhutan, honeymoons"
                ><input :id="id" v-model="details.speciality" class="input" maxlength="160" /></Field
            ><Toggle v-model="details.takes_leads" label="Gets new leads" />
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="editing = false">Cancel</button
            ><button form="member-form" class="btn btn-solid" :disabled="details.processing">Save</button></template
        >
    </Modal>
    <Modal
        v-model:open="leaving"
        :title="`Remove ${member.name}?`"
        sub="They are signed out at once and can't sign in again. Everything they did stays."
    >
        <Field v-if="numbers.open" v-slot="{ id }" :label="`Who takes over ${plural(numbers.open, 'open lead')}?`"
            ><select :id="id" v-model="heir" class="input">
                <option value="">Nobody yet, leave them as they are</option>
                <option v-for="person in colleagues" :key="person.id" :value="person.id">{{ person.name }}</option>
            </select></Field
        >
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="leaving = false">Cancel</button
            ><button type="button" class="btn btn-danger" @click="remove">Remove</button></template
        >
    </Modal>
</template>
