<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { allows, can, CHECK, MAKE } from '@/lib/access';
import { ago } from '@/lib/format';

/** The connected ad accounts, and when TravelSetu last looked at them. */
defineProps({ accounts: { type: Array, required: true } });
const busy = ref(false);
const look = () =>
    router.post(
        route('marketing.look'),
        {},
        { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) },
    );
</script>

<template>
    <section v-if="accounts.length" class="card mb-4 flex flex-wrap items-center gap-x-6 gap-y-3 !py-3.5" aria-label="Ad accounts">
        <p v-for="account in accounts" :key="account.provider" class="flex min-w-0 items-center gap-2.5 text-[13px]">
            <Icon :name="account.provider === 'google_ads' ? 'brand-google' : 'brand-meta'" :size="18" class="shrink-0" />
            <span class="min-w-0"
                ><span class="font-semibold">{{ account.provider === 'google_ads' ? 'Google Ads' : 'Meta Ads' }}</span
                ><span v-if="account.status === 'sandbox'" class="badge tone-amber ml-1.5">Practice</span
                ><span class="hint block" :class="account.error && '!text-red'">{{
                    account.error ?? (account.looked_at ? `Looked ${ago(account.looked_at)}` : 'First look is on its way')
                }}</span></span
            >
        </p>
        <button v-if="can('marketing', MAKE)" type="button" class="btn btn-ghost btn-sm ml-auto" :disabled="busy" @click="look">
            <Icon name="refresh" :size="15" />Look now
        </button>
    </section>
    <section v-else-if="allows('ads.automation')" class="card mb-4 flex flex-wrap items-center justify-between gap-3 !py-3.5">
        <p class="flex min-w-0 flex-1 items-center gap-2.5 text-[13px]">
            <Icon name="plug-connected" :size="18" class="shrink-0 text-g500" />
            <span
                >Connect Meta Ads or Google Ads, and campaigns, spend and leads come in by themselves. You can practise first, without an
                account.</span
            >
        </p>
        <Link v-if="can('settings', CHECK)" :href="route('settings.show', 'marketing')" class="btn btn-ghost btn-sm"
            >Connect an account</Link
        >
    </section>
</template>
