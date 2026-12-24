<script setup>
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import RightsGrid from '@/components/settings/RightsGrid.vue';
import Avatar from '@/components/ui/Avatar.vue';
import Badge from '@/components/ui/Badge.vue';
import CopyButton from '@/components/ui/CopyButton.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { ask } from '@/lib/confirm';
import { rightsText } from '@/lib/connections';
import { ago, date, plural } from '@/lib/format';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const me = computed(() => usePage().props.auth);
const most = computed(() => (me.value.isOwner ? {} : me.value.rights));
const active = computed(() => props.desk.members.filter((m) => m.is_active));
const gone = computed(() => props.desk.members.filter((m) => !m.is_active));
const roleOptions = computed(() =>
    props.desk.roles.filter(
        (role) =>
            me.value.isOwner ||
            (!role.is_owner && Object.entries(role.rights).every(([page, level]) => level <= (me.value.rights[page] ?? 0))),
    ),
);

const inviting = ref(false);
const link = ref('');
const own = ref(false);
const form = useForm({ name: '', email: '', role_id: null, rights: null });
const role = computed(() => props.desk.roles.find((r) => r.id === form.role_id));
function invite() {
    form.reset();
    form.clearErrors();
    form.role_id = roleOptions.value.find((r) => r.key === 'sales_agent')?.id ?? roleOptions.value.at(-1)?.id;
    own.value = false;
    link.value = '';
    inviting.value = true;
}
const tailor = (on) => ((own.value = on), (form.rights = on ? { ...role.value.rights } : null));
const pickRole = () => own.value && (form.rights = { ...role.value.rights });
const showLink = (page) => (link.value = page.props.flash.data?.link ?? '');
const send = () => form.post(route('settings.team.invite'), { preserveScroll: true, onSuccess: showLink });
const again = (invitation) =>
    router.post(
        route('settings.team.resend', invitation.id),
        {},
        { preserveScroll: true, preserveState: true, onSuccess: (page) => (showLink(page), (inviting.value = true)) },
    );
const revoke = (invitation) => router.delete(route('settings.team.revoke', invitation.id), { preserveScroll: true, preserveState: true });
const takes = (member, value) =>
    router.patch(route('settings.team.update', member.id), { takes_leads: value }, { preserveScroll: true, preserveState: true });
const back = (member) => router.post(route('settings.team.restore', member.id), {}, { preserveScroll: true, preserveState: true });

const editing = ref(null);
const roleOpen = ref(false);
const roleForm = useForm({ name: '', rights: {} });
function editRole(item, copy = null) {
    editing.value = item;
    roleForm.defaults({
        name: item?.name ?? '',
        rights: { ...(item ?? copy ?? props.desk.roles.find((r) => r.key === 'sales_agent') ?? props.desk.roles[1]).rights },
    });
    roleForm.reset();
    roleForm.clearErrors();
    roleOpen.value = true;
}
function saveRole() {
    const options = { preserveScroll: true, onSuccess: () => (roleOpen.value = false) };
    if (editing.value) roleForm.patch(route('settings.roles.update', editing.value.id), options);
    else roleForm.post(route('settings.roles.store'), options);
}
async function removeRole() {
    if (await ask(`Remove the role ${editing.value.name}?`, { action: 'Remove', danger: true }))
        router.delete(route('settings.roles.destroy', editing.value.id), {
            preserveScroll: true,
            onSuccess: () => (roleOpen.value = false),
        });
}
</script>

<template>
    <div class="flex flex-col gap-3">
        <section class="card card-flush">
            <div class="flex flex-wrap items-start justify-between gap-3 p-4 sm:p-5">
                <div>
                    <h2 class="h3">{{ plural(active.length, 'person', 'people') }} in the team</h2>
                    <p class="sub mt-0.5">
                        {{
                            desk.seats.limit === null
                                ? 'Your plan has no limit.'
                                : desk.seats.left
                                  ? `You can add ${desk.seats.left} more in your plan.`
                                  : `Your plan allows ${desk.seats.limit}.`
                        }}
                    </p>
                </div>
                <template v-if="checks"
                    ><button v-if="desk.seats.left !== 0" type="button" class="btn btn-cta btn-sm" @click="invite">
                        <Icon name="user-plus" :size="15" />Add someone</button
                    ><Link v-else :href="route('settings.show', 'plan')" class="btn btn-soft btn-sm">Get more seats</Link></template
                >
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Role</th>
                            <th>Knows best</th>
                            <th class="right">Open leads</th>
                            <th>Gets new leads</th>
                            <th>Last seen</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="member in active"
                            :key="member.id"
                            class="row-link"
                            @click="router.visit(route('settings.team.show', member.id))"
                        >
                            <td>
                                <Link :href="route('settings.team.show', member.id)" class="flex items-center gap-2.5" @click.stop
                                    ><Avatar :name="member.name" :photo="member.photo" :size="34" /><span class="min-w-0"
                                        ><b class="block truncate font-semibold"
                                            >{{ member.name }}<span v-if="member.is_me" class="font-normal text-ink3"> (you)</span></b
                                        ><span class="hint block truncate">{{ member.email }}</span></span
                                    ></Link
                                >
                            </td>
                            <td>
                                <Badge :tone="member.is_owner ? 'green' : 'gray'">{{ member.role.name }}</Badge><span class="hint block"
                                    >{{ rightsText(member.rights) }}{{ member.own_rights ? ', changed for this person' : '' }}</span
                                >
                            </td>
                            <td>{{ member.speciality }}</td>
                            <td class="right num">{{ member.open_leads }}</td>
                            <td @click.stop>
                                <Toggle
                                    bare
                                    :model-value="member.takes_leads"
                                    :label="`${member.name} gets new leads`"
                                    :disabled="!checks || (member.is_owner && !me.isOwner)"
                                    @update:model-value="(value) => takes(member, value)"
                                />
                            </td>
                            <td class="whitespace-nowrap text-ink3">{{ member.last_seen_at ? ago(member.last_seen_at) : 'Never' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <ul v-if="desk.invitations.length" class="border-t border-line px-5 py-1">
                <li
                    v-for="invitation in desk.invitations"
                    :key="invitation.id"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1.5 border-t border-line py-3 first:border-0"
                >
                    <Icon name="mail" :size="17" class="text-ink3" /><span class="min-w-0 flex-1 basis-52"
                        ><b class="text-[13px]">{{ invitation.name }}</b
                        ><span class="hint block truncate"
                            >{{ invitation.email }}, {{ invitation.role }}.
                            {{
                                invitation.is_open ? `Invited, valid until ${date(invitation.expires_at)}` : 'The link is too old now'
                            }}</span
                        ></span
                    ><template v-if="checks"
                        ><button type="button" class="btn btn-ghost btn-sm" @click="again(invitation)">Send again</button
                        ><button type="button" class="btn btn-plain btn-sm" @click="revoke(invitation)">Take back</button></template
                    >
                </li>
            </ul>
            <details v-if="gone.length" class="border-t border-line px-5 py-3 text-[13px]">
                <summary class="cursor-pointer font-medium text-ink3">
                    {{ plural(gone.length, 'person', 'people') }} no longer in the team
                </summary>
                <ul class="mt-2">
                    <li v-for="member in gone" :key="member.id" class="flex items-center gap-3 py-2">
                        <Avatar :name="member.name" :photo="member.photo" :size="30" /><span class="min-w-0 flex-1 truncate"
                            >{{ member.name }}<span class="hint"> {{ member.email }}</span></span
                        ><button v-if="checks" type="button" class="btn btn-ghost btn-sm" @click="back(member)">Bring back</button>
                    </li>
                </ul>
            </details>
        </section>

        <section class="card">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="h3">Roles</h2>
                    <p class="sub mt-0.5">A role says what people may do on each page. You can also change it for one person.</p>
                </div>
                <button v-if="checks" type="button" class="btn btn-soft btn-sm" @click="editRole(null)">
                    <Icon name="plus" :size="15" />New role
                </button>
            </div>
            <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                <button
                    v-for="item in desk.roles"
                    :key="item.id"
                    type="button"
                    class="flex items-center gap-3 rounded-2xl border border-line p-3.5 text-left hover:bg-soft"
                    @click="editRole(item)"
                >
                    <span class="min-w-0 flex-1"
                        ><b class="block text-[13.5px]">{{ item.name }}</b
                        ><span class="hint">{{ rightsText(item.rights) }}</span></span
                    ><span class="hint shrink-0">{{ plural(item.people, 'person', 'people') }}</span>
                </button>
            </div>
        </section>
    </div>

    <Modal
        v-model:open="inviting"
        :title="link ? 'The invitation is on its way' : 'Add someone to the team'"
        :sub="
            link
                ? 'You can also send this link yourself. It works once, for 7 days.'
                : 'They get an email with a link to choose a password.'
        "
        :width="own ? '760px' : '520px'"
    >
        <div v-if="link" class="flex items-center gap-2 rounded-xl bg-soft px-3 py-2.5">
            <code class="min-w-0 flex-1 truncate text-[12px]">{{ link }}</code><CopyButton :text="link" class="btn btn-solid btn-sm" />
        </div>
        <form v-else id="invite-form" class="flex flex-col gap-4" @submit.prevent="send">
            <div class="grid gap-4 sm:grid-cols-2">
                <Field v-slot="{ id }" label="Name" :error="form.errors.name"
                    ><input :id="id" v-model="form.name" class="input" maxlength="120" /></Field
                ><Field v-slot="{ id }" label="Email" :error="form.errors.email"
                    ><input :id="id" v-model="form.email" type="email" class="input" maxlength="255"
                /></Field>
            </div>
            <Field v-slot="{ id }" label="Role" :error="form.errors.role_id" :hint="role ? rightsText(role.rights) : ''"
                ><select :id="id" v-model="form.role_id" class="input" @change="pickRole">
                    <option v-for="item in roleOptions" :key="item.id" :value="item.id">{{ item.name }}</option>
                </select></Field
            >
            <Toggle
                v-if="role && !role.is_owner"
                :model-value="own"
                label="Change the rights for this person"
                text="They start from the role."
                @update:model-value="tailor"
            />
            <RightsGrid v-if="own && form.rights" v-model="form.rights" :most="most" />
        </form>
        <template #foot
            ><template v-if="link"><button type="button" class="btn btn-solid" @click="inviting = false">Done</button></template
            ><template v-else
                ><button type="button" class="btn btn-ghost" @click="inviting = false">Cancel</button
                ><button form="invite-form" class="btn btn-solid" :disabled="form.processing">Send the invitation</button></template
            ></template
        >
    </Modal>

    <Modal
        v-model:open="roleOpen"
        :title="editing ? editing.name : 'New role'"
        :sub="editing?.is_owner ? 'The owner can always do everything.' : 'Everyone with this role gets these rights at once.'"
        width="780px"
    >
        <form id="role-form" @submit.prevent="saveRole">
            <Field v-if="!editing?.is_owner && checks" v-slot="{ id }" label="Name" class="mb-4 sm:w-72" :error="roleForm.errors.name"
                ><input :id="id" v-model="roleForm.name" class="input" maxlength="60"
            /></Field>
            <p v-if="roleForm.errors.rights" class="error mb-3">{{ roleForm.errors.rights }}</p>
            <RightsGrid v-model="roleForm.rights" :disabled="!checks || editing?.is_owner" :most="most" />
        </form>
        <template v-if="checks && !editing?.is_owner" #foot
            ><button v-if="editing && !editing.is_system" type="button" class="btn btn-danger mr-auto" @click="removeRole">Remove</button
            ><button type="button" class="btn btn-ghost" @click="roleOpen = false">Cancel</button
            ><button form="role-form" class="btn btn-solid" :disabled="roleForm.processing">Save</button></template
        >
    </Modal>
</template>
