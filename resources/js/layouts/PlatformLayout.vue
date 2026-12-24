<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import ConfirmBox from '@/components/ui/ConfirmBox.vue';
import PasswordBox from '@/components/ui/PasswordBox.vue';
import Toasts from '@/components/ui/Toasts.vue';
import { notice } from '@/lib/notice';

/** The admin area for the people who run TravelSetu. */
const page = usePage();
const items = [
    ['platform.home', 'Overview', 'layout-dashboard'],
    ['platform.agencies.index', 'Agencies', 'building-store', 'platform.agencies.*'],
    ['platform.plans.index', 'Plans', 'diamond'],
    ['platform.account', 'Account', 'user'],
];
const current = computed(() => page.url && items.find(([name, , , match]) => route().current(match ?? name))?.[0]);
watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) notice(flash.success);
        if (flash?.error) notice(flash.error, 'error');
    },
    { immediate: true },
);
</script>

<template>
    <a href="#content" class="btn btn-solid fixed top-2 left-2 z-[90] -translate-y-20 focus:translate-y-0">Skip to the page</a>
    <header class="deep">
        <div class="mx-auto flex max-w-[1240px] flex-wrap items-center gap-x-6 gap-y-3 px-4 py-3 sm:px-6">
            <Link :href="route('platform.home')" class="flex items-center gap-3 text-white"
                ><span class="flex size-9 items-center justify-center rounded-xl bg-white/15"><Icon name="logo" :size="20" /></span
                ><span class="font-serif text-[23px]">TravelSetu</span
                ><span class="rounded-full bg-white/15 px-2.5 py-0.5 text-[11px] font-semibold">Admin</span></Link
            >
            <nav class="order-3 flex w-full gap-1 overflow-x-auto sm:order-none sm:w-auto sm:flex-1" aria-label="Admin">
                <Link
                    v-for="[name, label, icon] in items"
                    :key="name"
                    :href="route(name)"
                    class="flex items-center gap-2 rounded-xl px-3 py-2 text-[13px] font-medium whitespace-nowrap"
                    :class="current === name ? 'bg-white/20 text-white' : 'text-[#bfe6d8] hover:bg-white/10 hover:text-white'"
                    :aria-current="current === name ? 'page' : undefined"
                    ><Icon :name="icon" :size="16" class="max-sm:hidden" />{{ label }}</Link
                >
            </nav>
            <button
                type="button"
                class="ml-auto flex items-center gap-2 text-[13px] text-[#bfe6d8] hover:text-white"
                @click="router.post(route('logout'))"
            >
                <Icon name="logout" :size="16" />Sign out
            </button>
        </div>
    </header>
    <main id="content" class="mx-auto max-w-[1240px] px-4 pt-6 pb-20 sm:px-6"><slot /></main>
    <Toasts />
    <ConfirmBox />
    <PasswordBox />
</template>
