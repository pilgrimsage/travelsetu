<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import { money } from '@/lib/format';

/** TCS on one trip: how much, at which rate and why. A maker can add it, leave it off or fill in the PAN. */
const props = defineProps({
    trip: { type: Object, required: true },
    tcs: { type: Object, required: true },
    pan: { type: String, default: null },
    maker: Boolean,
});
const leaving = ref(false);
const adding = ref(false);
const reasons = ['The traveller does not live in India', 'Only a ticket or only a hotel, not a package'];
const off = useForm({ collect: false, note: '' });
const number = useForm({ pan: '' });
const start = (box, form) => (form.reset(), form.clearErrors(), (box.value = true));
const startLeaving = () => start(leaving, off);
const startAdding = () => start(adding, number);
const collect = () => router.patch(route('payments.tcs', props.trip.id), { collect: true }, { preserveScroll: true });
const leave = () => off.patch(route('payments.tcs', props.trip.id), { preserveScroll: true, onSuccess: () => (leaving.value = false) });
const save = () => number.patch(route('payments.pan', props.trip.id), { preserveScroll: true, onSuccess: () => (adding.value = false) });
</script>

<template>
    <section class="card">
        <h2 class="h3">TCS</h2>
        <template v-if="tcs.collects">
            <p class="hint">Income tax you pass on to the government, under {{ tcs.law }}. It is not in your profit.</p>
            <ul class="rows mt-1 text-[13px]">
                <li>
                    <span class="text-ink3">On this trip</span><b class="num font-semibold">{{ money(tcs.amount, trip.currency) }}</b>
                </li>
                <li>
                    <span class="text-ink3">Received so far</span><b class="num font-semibold">{{ money(tcs.received, trip.currency) }}</b>
                </li>
                <li>
                    <span class="text-ink3">PAN</span><b v-if="pan" class="num font-medium">{{ pan }}</b
                    ><button v-else-if="maker" type="button" class="btn btn-soft btn-sm" @click="startAdding">Add the PAN</button
                    ><span v-else class="text-mut">Not filled in</span>
                </li>
            </ul>
            <p v-if="!pan" class="hint mt-1">Without a PAN the rate is {{ tcs.percent }}%. With one it is {{ tcs.percent_with_pan }}%.</p>
            <button v-if="maker && trip.status !== 'cancelled'" type="button" class="btn btn-ghost btn-sm mt-3" @click="startLeaving">
                Leave it off this trip
            </button>
        </template>
        <template v-else>
            <p class="hint">
                {{
                    tcs.note
                        ? `Left off: ${tcs.note}`
                        : tcs.abroad
                          ? 'This trip goes abroad, so TCS is usually due. Its invoices have none yet.'
                          : 'This trip looks like it stays in India, so there is no TCS.'
                }}
            </p>
            <div v-if="maker && trip.status !== 'cancelled'" class="mt-3 flex flex-wrap gap-1.5">
                <button type="button" class="btn btn-sm" :class="tcs.abroad && !tcs.note ? 'btn-soft' : 'btn-ghost'" @click="collect">
                    Add TCS
                </button>
                <button v-if="tcs.abroad && !tcs.note" type="button" class="btn btn-ghost btn-sm" @click="startLeaving">
                    Leave it off
                </button>
            </div>
        </template>

        <Modal
            v-model:open="leaving"
            title="Leave TCS off this trip"
            sub="Open invoices get lower. What is already paid stays as it is."
            width="460px"
        >
            <form id="tcs-off-form" @submit.prevent="leave">
                <Field v-slot="{ id }" label="Why?" hint="Kept for your accountant." :error="off.errors.note"
                    ><input :id="id" v-model="off.note" class="input" maxlength="200" required
                /></Field>
                <div class="mt-2.5 flex flex-wrap gap-1.5">
                    <button
                        v-for="reason in reasons"
                        :key="reason"
                        type="button"
                        class="chip"
                        :class="{ on: off.note === reason }"
                        @click="off.note = reason"
                    >
                        {{ reason }}
                    </button>
                </div>
            </form>
            <template #foot
                ><button type="button" class="btn btn-ghost" @click="leaving = false">Cancel</button
                ><button form="tcs-off-form" class="btn btn-cta" :disabled="off.processing">Leave it off</button></template
            >
        </Modal>
        <Modal
            v-model:open="adding"
            title="Add the PAN"
            :sub="`The rate on open invoices goes from ${tcs.percent}% to ${tcs.percent_with_pan}%.`"
            width="420px"
        >
            <form id="pan-form" @submit.prevent="save">
                <Field v-slot="{ id }" label="PAN of the person who pays" :error="number.errors.pan"
                    ><input
                        :id="id"
                        v-model.trim="number.pan"
                        class="input uppercase"
                        maxlength="10"
                        autocomplete="off"
                        placeholder="AAAAA0000A"
                        required
                /></Field>
            </form>
            <template #foot
                ><button type="button" class="btn btn-ghost" @click="adding = false">Cancel</button
                ><button form="pan-form" class="btn btn-cta" :disabled="number.processing">Save</button></template
            >
        </Modal>
    </section>
</template>
