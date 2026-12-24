<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import Paper from '@/components/itineraries/Paper.vue';
import Note from '@/components/public/Note.vue';
import Sign from '@/components/public/Sign.vue';
import Field from '@/components/ui/Field.vue';
import Modal from '@/components/ui/Modal.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { date, money } from '@/lib/format';

const props = defineProps({
    doc: { type: Object, required: true },
    look: { type: Object, required: true },
    plan: { type: Object, required: true },
    name: { type: String, default: '' },
    pay: { type: Object, default: null },
    preview: Boolean,
});

const isApproved = computed(() => props.plan.approved_at !== null);
const canAnswer = computed(() => !props.preview && !props.plan.newer && !isApproved.value);
const box = ref({ approve: false, change: false });

const approval = useForm({ name: props.name ?? '', agree: false });
const approve = () =>
    approval.post(route('public.itinerary.approve', props.plan.token), {
        preserveScroll: 'errors',
        onSuccess: () => (box.value.approve = false),
    });

const change = useForm({ text: '' });
const askChange = () =>
    change.post(route('public.itinerary.change', props.plan.token), {
        preserveScroll: 'errors',
        onSuccess: () => ((box.value.change = false), change.reset()),
    });
function startChange(text = '') {
    change.text ||= text;
    box.value.change = true;
}
</script>

<template>
    <PublicLayout width="860px" :preview="preview ? 'This is what your traveller sees. Only they can approve it.' : ''">
        <div class="mb-5 flex flex-col gap-3 empty:hidden">
            <Note v-if="plan.newer" tone="blue" icon="refresh" title="There is a newer version of this plan"
                >This one is kept so you can compare.<template #action
                    ><a :href="plan.newer" class="btn btn-solid btn-sm self-center">Open it</a></template
                ></Note
            >
            <Note v-else-if="isApproved" icon="circle-check" title="You approved this plan"
                >Signed by {{ plan.approved_by }} on {{ date(plan.approved_at) }}.<template v-if="!pay">
                    We will send you the next step soon.</template
                ></Note
            >
            <Note v-else-if="plan.expired" tone="amber" icon="clock" title="This price has run out"
                >It was valid until {{ date(plan.valid_until) }}. Ask us for today’s price.</Note
            >
            <Note v-if="plan.change_request && !isApproved && !plan.newer" tone="blue" icon="message" title="You asked for a change"
                >“{{ plan.change_request }}” We are working on it and will send you a new version.</Note
            >
            <Note v-if="pay && !preview" tone="coral" icon="credit-card" :title="`${pay.title}: ${money(pay.amount, pay.currency)}`"
                ><template v-if="pay.due_on">Due on {{ date(pay.due_on) }}.</template
                ><template #action><a :href="pay.url" class="btn btn-cta btn-sm self-center">Pay now</a></template></Note
            >
        </div>

        <Paper :doc="doc" :look="look" />
        <p class="mt-5 text-center">
            <a :href="route('public.itinerary.pdf', plan.token)" target="_blank" class="btn btn-ghost"
                ><Icon name="download" :size="17" />Save as PDF</a
            >
        </p>

        <template #bar>
            <div
                v-if="canAnswer"
                class="sticky bottom-0 z-20 border-t border-line bg-card px-4 pt-3 pb-[max(12px,env(safe-area-inset-bottom))] shadow-lg"
            >
                <div class="mx-auto flex max-w-[860px] items-center gap-3">
                    <p class="mr-auto max-sm:hidden">
                        <b v-if="doc.price.per_person" class="num block text-[16px]"
                            >{{ doc.price.per_person }} <span class="text-[12.5px] font-normal text-ink3">per person</span></b
                        ><span v-if="doc.price.valid_until && !plan.expired" class="hint">Valid until {{ doc.price.valid_until }}</span>
                    </p>
                    <button
                        type="button"
                        class="btn btn-ghost btn-lg max-sm:flex-1 max-sm:px-3"
                        @click="startChange(plan.expired ? 'Please send me today’s price for this plan.' : '')"
                    >
                        {{ plan.expired ? 'Ask for a new price' : 'Ask for a change' }}
                    </button>
                    <button
                        v-if="!plan.expired"
                        type="button"
                        class="btn btn-cta btn-lg max-sm:flex-1 max-sm:px-3"
                        @click="box.approve = true"
                    >
                        <Icon name="check" :size="18" />Approve plan
                    </button>
                </div>
            </div>
        </template>

        <Modal v-model:open="box.approve" title="Approve this plan" sub="Nothing is paid now. We confirm your booking next.">
            <form id="approve" @submit.prevent="approve">
                <Sign v-model:name="approval.name" v-model:agree="approval.agree" :errors="approval.errors"
                    >I have read the plan, what is included, what is not included and the notes, and I approve it.</Sign
                >
            </form>
            <template #foot
                ><button type="button" class="btn btn-ghost" @click="box.approve = false">Not yet</button
                ><button type="submit" form="approve" class="btn btn-cta" :disabled="approval.processing">
                    {{ approval.processing ? 'Saving…' : 'Approve' }}
                </button></template
            >
        </Modal>

        <Modal
            v-model:open="box.change"
            title="What should we change?"
            sub="For example another hotel, one more night or a different date."
        >
            <form id="change" @submit.prevent="askChange">
                <Field v-slot="{ id, invalid }" label="Your message" :error="change.errors.text">
                    <textarea :id="id" v-model="change.text" class="input" rows="5" maxlength="1000" :aria-invalid="invalid" />
                </Field>
            </form>
            <template #foot
                ><button type="button" class="btn btn-ghost" @click="box.change = false">Cancel</button
                ><button type="submit" form="change" class="btn btn-solid" :disabled="change.processing">
                    {{ change.processing ? 'Sending…' : 'Send' }}
                </button></template
            >
        </Modal>
    </PublicLayout>
</template>
