<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import PlanCards from '@/components/billing/PlanCards.vue';
import Usage from '@/components/billing/Usage.vue';

defineProps({ desk: { type: Object, required: true } });
const busy = ref(false);
const pick = (plan, cycle) =>
    router.post(
        route('billing.checkout'),
        { plan: plan.code, cycle },
        { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) },
    );
</script>

<template>
    <div class="grid items-start gap-3 xl:grid-cols-[minmax(0,1fr)_280px]">
        <PlanCards
            :plans="desk.plans"
            :subscription="desk.subscription"
            :tax-percent="desk.tax_percent"
            :disabled="!$page.props.auth.isOwner"
            :busy="busy"
            @pick="pick"
        />
        <aside class="card">
            <h2 class="h3 mb-3">What you use</h2>
            <Usage :usage="desk.usage" /><Link :href="route('billing.show')" class="btn btn-ghost btn-sm mt-5 w-full"
                >Invoices and payments</Link
            >
            <p v-if="!$page.props.auth.isOwner" class="hint mt-3">Only the owner can change the plan.</p>
        </aside>
    </div>
</template>
