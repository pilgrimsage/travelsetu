<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import ShareBox from '@/components/account/ShareBox.vue';
import Badge from '@/components/ui/Badge.vue';
import Empty from '@/components/ui/Empty.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { can, CHECK, MAKE } from '@/lib/access';
import { ask } from '@/lib/confirm';
import { getJson } from '@/lib/http';
import { notice } from '@/lib/notice';
import { confirmPassword } from '@/lib/password';

defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const maySend = can('inbox', MAKE) && (can('payments', MAKE) || can('settings', CHECK));
const maySee = can('payments', MAKE) || can('settings', MAKE);
const numbers = ref({});
async function reveal(bank) {
    if (numbers.value[bank.id]) return delete numbers.value[bank.id];
    try {
        numbers.value[bank.id] = (await getJson(route('account.banks.show', bank.id))).number;
    } catch (error) {
        notice(error.message, 'error');
    }
}

const open = ref(false);
const editing = ref(null);
const form = useForm({ label: '', bank_name: '', account_name: '', account_number: '', ifsc: '', branch: '' });
async function edit(bank) {
    if (!(await confirmPassword())) return;
    editing.value = bank;
    form.defaults({
        label: bank?.label ?? '',
        bank_name: bank?.bank_name ?? '',
        account_name: bank?.account_name ?? '',
        account_number: '',
        ifsc: bank?.ifsc ?? '',
        branch: bank?.branch ?? '',
    });
    form.reset();
    form.clearErrors();
    open.value = true;
}
function save() {
    const options = { preserveScroll: true, onSuccess: () => ((open.value = false), (numbers.value = {})) };
    if (editing.value) form.patch(route('account.banks.update', editing.value.id), options);
    else form.post(route('account.banks.store'), options);
}
async function primary(bank) {
    if (await confirmPassword())
        router.patch(route('account.banks.update', bank.id), { make_primary: true }, { preserveScroll: true, preserveState: true });
}
async function remove(bank) {
    if ((await ask(`Remove the account ending in ${bank.account_last4}?`, { action: 'Remove', danger: true })) && (await confirmPassword()))
        router.delete(route('account.banks.destroy', bank.id), { preserveScroll: true, preserveState: true });
}
const sending = ref(false);
const parcel = ref(null);
const send = (bank) => ((parcel.value = bank), (sending.value = true));
</script>

<template>
    <div class="grid items-start gap-3 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <section class="card">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="h3">Bank accounts</h2>
                    <p class="sub mt-0.5">For travellers who pay by bank transfer.</p>
                </div>
                <button v-if="checks" type="button" class="btn btn-soft btn-sm" @click="edit(null)">
                    <Icon name="plus" :size="15" />Add an account
                </button>
            </div>
            <ul v-if="desk.banks.length" class="mt-4 flex flex-col gap-3">
                <li v-for="bank in desk.banks" :key="bank.id" class="rounded-2xl border border-line p-4">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="tone-blue flex size-9 items-center justify-center rounded-xl"
                            ><Icon name="building-bank" :size="18" /></span
                        ><b class="min-w-0 flex-1 text-[14px]">{{ bank.label || bank.bank_name }}</b
                        ><Badge v-if="bank.is_primary" tone="green">Main account</Badge>
                    </div>
                    <dl class="rows mt-3 text-[13px]">
                        <div
                            v-for="[label, value] in [
                                ['Bank', bank.bank_name],
                                ['Account holder', bank.account_name],
                            ]"
                            :key="label"
                            class="flex justify-between gap-4 py-1.5"
                        >
                            <dt class="text-ink3">{{ label }}</dt>
                            <dd class="text-right font-medium">{{ value }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-4 py-1.5">
                            <dt class="text-ink3">Account number</dt>
                            <dd class="num flex items-center gap-2 font-medium">
                                {{ numbers[bank.id] ?? `•••• ${bank.account_last4}`
                                }}<button v-if="maySee" type="button" class="link text-[12px]" @click="reveal(bank)">
                                    {{ numbers[bank.id] ? 'Hide' : 'Show' }}
                                </button>
                            </dd>
                        </div>
                        <div
                            v-for="[label, value] in [
                                ['IFSC', bank.ifsc],
                                ['Branch', bank.branch],
                            ].filter((row) => row[1])"
                            :key="label"
                            class="flex justify-between gap-4 py-1.5"
                        >
                            <dt class="text-ink3">{{ label }}</dt>
                            <dd class="text-right font-medium">{{ value }}</dd>
                        </div>
                    </dl>
                    <div class="mt-3 flex flex-wrap gap-2 border-t border-line pt-3">
                        <button v-if="maySend" type="button" class="btn btn-cta btn-sm" @click="send(bank)">
                            <Icon name="send" :size="15" />Send to a traveller</button
                        ><template v-if="checks"
                            ><button type="button" class="btn btn-ghost btn-sm" @click="edit(bank)">
                                <Icon name="pencil" :size="15" />Change</button
                            ><button v-if="!bank.is_primary" type="button" class="btn btn-plain btn-sm" @click="primary(bank)">
                                Make it the main one</button
                            ><button type="button" class="btn btn-plain btn-sm" @click="remove(bank)">Remove</button></template
                        >
                    </div>
                </li>
            </ul>
            <Empty
                v-else
                small
                icon="building-bank"
                title="No bank account yet"
                text="Add one, so travellers can also pay by bank transfer."
            />
            <p class="hint mt-4 flex items-start gap-1.5">
                <Icon name="lock" :size="14" class="mt-0.5" />Numbers are stored encrypted. Every change asks for your password and is
                written in the activity list.
            </p>
        </section>
        <section class="card">
            <h2 class="h3">Online payments</h2>
            <p class="sub mt-0.5">With Razorpay the money goes to the bank account you gave Razorpay, not to one on this page.</p>
            <p class="mt-3">
                <Badge :tone="{ connected: 'green', sandbox: 'amber', error: 'red' }[desk.gateway] ?? 'gray'">{{
                    { connected: 'Razorpay is connected', sandbox: 'Practice, no real money', error: 'Razorpay needs attention' }[
                        desk.gateway
                    ] ?? 'Razorpay is off'
                }}</Badge>
            </p>
            <p v-if="desk.gateway === 'disconnected'" class="mt-3 text-[13px] text-ink2">
                Payment links show your main bank account until you connect it.
            </p>
            <div class="mt-4 flex flex-col items-start gap-2">
                <Link v-if="can('settings')" :href="route('settings.show', 'connections')" class="link text-[13px]">Open connections</Link
                ><Link v-if="can('settings')" :href="route('settings.show', 'other')" class="link text-[13px]"
                    >Advance, reminders and invoice numbers</Link
                ><Link v-if="can('payments')" :href="route('payments.index')" class="link text-[13px]">How your invoices look</Link>
            </div>
        </section>
    </div>

    <Modal
        v-model:open="open"
        :title="editing ? 'Change the account' : 'Add a bank account'"
        sub="Check every digit. A wrong number sends money to a stranger."
        width="560px"
    >
        <form id="bank-form" class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
            <Field v-slot="{ id }" label="Name for your team" optional class="sm:col-span-2" :error="form.errors.label"
                ><input :id="id" v-model="form.label" class="input" maxlength="60" placeholder="Main current account"
            /></Field>
            <Field v-slot="{ id }" label="Bank" :error="form.errors.bank_name"
                ><input :id="id" v-model="form.bank_name" class="input" maxlength="120"
            /></Field>
            <Field v-slot="{ id }" label="Account holder" :error="form.errors.account_name"
                ><input :id="id" v-model="form.account_name" class="input" maxlength="120"
            /></Field>
            <Field
                v-slot="{ id }"
                label="Account number"
                class="sm:col-span-2"
                :hint="editing ? `Leave it empty to keep the one ending in ${editing.account_last4}.` : ''"
                :error="form.errors.account_number"
                ><input :id="id" v-model="form.account_number" class="input num" inputmode="numeric" maxlength="34" autocomplete="off"
            /></Field>
            <Field v-slot="{ id }" label="IFSC" optional :error="form.errors.ifsc"
                ><input :id="id" v-model="form.ifsc" class="input uppercase" maxlength="11" placeholder="HDFC0000123"
            /></Field>
            <Field v-slot="{ id }" label="Branch" optional :error="form.errors.branch"
                ><input :id="id" v-model="form.branch" class="input" maxlength="120"
            /></Field>
        </form>
        <template #foot
            ><button type="button" class="btn btn-ghost" @click="open = false">Cancel</button
            ><button form="bank-form" class="btn btn-solid" :disabled="form.processing">Save</button></template
        >
    </Modal>
    <ShareBox v-model:open="sending" what="bank" :bank="parcel" />
</template>
