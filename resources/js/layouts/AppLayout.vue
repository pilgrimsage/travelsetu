<script setup>
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import GlobalSearch from '@/components/shell/GlobalSearch.vue';
import Notifications from '@/components/shell/Notifications.vue';
import SideMenu from '@/components/shell/SideMenu.vue';
import TeamBubble from '@/components/shell/TeamBubble.vue';
import Avatar from '@/components/ui/Avatar.vue';
import ConfirmBox from '@/components/ui/ConfirmBox.vue';
import Menu from '@/components/ui/Menu.vue';
import PasswordBox from '@/components/ui/PasswordBox.vue';
import Toasts from '@/components/ui/Toasts.vue';
import { can } from '@/lib/access';
import { plural } from '@/lib/format';
import { allItems } from '@/lib/menu';
import { notice } from '@/lib/notice';

const page = usePage();
const user = computed(() => page.props.auth);
const agency = computed(() => page.props.agency);
const preferences = computed(() => user.value?.preferences ?? {});
const current = computed(() => page.url && allItems.find((item) => route().current(item.match)));

const mode = ref(preferences.value.menu ?? 'full');
const theme = ref(preferences.value.theme ?? 'light');
const drawer = ref(false);
const searching = ref(false);
const bell = ref(false);

const save = (data) => router.patch(route('preferences.update'), data, { preserveScroll: true, preserveState: true, only: ['auth'] });
function toggleMenu() {
    if (window.innerWidth < 1024) {
        drawer.value = true;
        return;
    }
    mode.value = { full: 'icons', icons: 'hidden', hidden: 'full' }[mode.value];
    save({ menu: mode.value });
}
function toggleTheme() {
    theme.value = theme.value === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = theme.value;
    save({ theme: theme.value });
}

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) notice(flash.success);
        if (flash?.error) notice(flash.error, 'error');
    },
    { immediate: true },
);
watch(
    () => preferences.value.menu,
    (value) => value && (mode.value = value),
);
/** On a phone, a row of tabs scrolls sideways. Keep the chosen one in sight. */
async function showTab() {
    await nextTick();
    document.querySelectorAll('#content nav > [aria-current]').forEach((tab) => {
        const row = tab.parentElement;
        if (row.scrollWidth > row.clientWidth)
            row.scrollLeft += tab.getBoundingClientRect().left - row.getBoundingClientRect().left - (row.clientWidth - tab.clientWidth) / 2;
    });
}
onMounted(showTab);
onBeforeUnmount(
    router.on('navigate', () => {
        drawer.value = false;
        searching.value = false;
        showTab();
    }),
);
</script>

<template>
    <a href="#content" class="btn btn-solid fixed top-2 left-2 z-[90] -translate-y-20 focus:translate-y-0">Skip to the page</a>
    <div class="flex min-h-dvh">
        <aside
            v-if="mode !== 'hidden'"
            class="scroll-thin sticky top-0 hidden h-dvh shrink-0 overflow-y-auto px-3.5 pb-8 lg:block"
            :class="mode === 'icons' ? 'w-[76px]' : 'w-[246px]'"
        >
            <Link :href="route('home')" class="flex h-[76px] items-center gap-3 px-2" aria-label="TravelSetu home">
                <span class="deep flex size-9 shrink-0 items-center justify-center rounded-xl"><Icon name="logo" :size="20" /></span>
                <span v-if="mode === 'full'" class="font-serif text-[23px]">TravelSetu</span>
            </Link>
            <SideMenu :icons-only="mode === 'icons'" />
        </aside>

        <Transition name="fade"
            ><div v-if="drawer" class="fixed inset-0 z-40 bg-[#062b22]/45 lg:hidden" @click="drawer = false"
        /></Transition>
        <Transition
            enter-active-class="transition-transform duration-200"
            leave-active-class="transition-transform duration-200"
            enter-from-class="-translate-x-full"
            leave-to-class="-translate-x-full"
        >
            <aside
                v-if="drawer"
                class="fixed inset-y-0 left-0 z-40 w-[270px] overflow-y-auto bg-page px-3.5 pb-8 shadow-lg lg:hidden"
                @keydown.escape="drawer = false"
            >
                <div class="flex h-[68px] items-center justify-between px-2">
                    <span class="font-serif text-[23px]">TravelSetu</span>
                    <button type="button" class="btn btn-ghost btn-icon" aria-label="Close the menu" @click="drawer = false">
                        <Icon name="x" />
                    </button>
                </div>
                <SideMenu />
            </aside>
        </Transition>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="no-print sticky top-0 z-30 flex h-[68px] items-center gap-2.5 bg-(--top) px-4 backdrop-blur-md sm:gap-3 sm:px-7">
                <button type="button" class="btn btn-icon size-10 bg-card shadow-sm" aria-label="Change the side menu" @click="toggleMenu">
                    <Icon name="menu-2" />
                </button>
                <div class="hidden min-w-0 flex-1 md:block">
                    <p class="clamp-1 text-[11.5px] text-mut">{{ agency?.name }}</p>
                    <p class="clamp-1 text-[15px] leading-tight font-semibold">{{ current?.label ?? 'My account' }}</p>
                </div>
                <div class="hidden w-full max-w-[290px] md:block"><GlobalSearch /></div>
                <span class="flex-1 md:hidden" />
                <button
                    type="button"
                    class="btn btn-icon size-10 bg-card shadow-sm md:hidden"
                    aria-label="Search"
                    @click="searching = !searching"
                >
                    <Icon name="search" />
                </button>
                <button
                    type="button"
                    class="btn btn-icon hidden size-10 bg-card shadow-sm sm:inline-flex"
                    :aria-label="theme === 'dark' ? 'Use the light look' : 'Use the dark look'"
                    @click="toggleTheme"
                >
                    <Icon :name="theme === 'dark' ? 'sun' : 'moon'" />
                </button>
                <button
                    type="button"
                    class="btn btn-icon relative size-10 bg-card shadow-sm"
                    :aria-label="`Notifications, ${page.props.counts?.alerts ?? 0} unread`"
                    @click="bell = true"
                >
                    <Icon name="bell" />
                    <span
                        v-if="page.props.counts?.alerts"
                        class="absolute -top-1 -right-1 min-w-[18px] rounded-full bg-cta px-1 text-center text-[10px] leading-[18px] font-bold text-white"
                        >{{ page.props.counts.alerts > 99 ? '99+' : page.props.counts.alerts }}</span
                    >
                </button>
                <Menu width="230px">
                    <template #trigger="{ toggle, open }">
                        <button
                            type="button"
                            class="flex items-center gap-2.5 rounded-xl bg-card p-1 shadow-sm sm:pr-3"
                            aria-haspopup="menu"
                            :aria-expanded="open"
                            aria-label="Your account"
                            @click.stop="toggle"
                        >
                            <Avatar :name="user?.name" :photo="user?.photo" :size="32" />
                            <span class="hidden max-w-[150px] text-left leading-tight xl:block">
                                <span class="clamp-1 block text-[13px] font-semibold">{{ user?.name }}</span>
                                <span class="clamp-1 block text-[11px] text-mut">{{ user?.role }}</span>
                            </span>
                            <Icon name="chevron-down" :size="14" class="hidden text-mut sm:block" />
                        </button>
                    </template>
                    <template #default="{ close }">
                        <Link class="item" :href="route('account.show')" @click="close"><Icon name="user" />My profile</Link>
                        <Link v-if="can('settings')" class="item" :href="route('account.show', 'business')" @click="close"
                            ><Icon name="building" />Business details</Link
                        >
                        <Link class="item" :href="route('account.show', 'card')" @click="close"><Icon name="qrcode" />My digital card</Link>
                        <Link v-if="can('settings')" class="item" :href="route('billing.show')" @click="close"
                            ><Icon name="credit-card" />Plan and billing</Link
                        >
                        <button type="button" class="item sm:hidden" @click="toggleTheme"><Icon name="moon" />Change the look</button>
                        <Link v-if="user?.isPlatformAdmin" class="item" :href="route('platform.home')" @click="close"
                            ><Icon name="shield-check" />Platform admin</Link
                        >
                        <hr />
                        <button type="button" class="item" @click="router.post(route('logout'))"><Icon name="logout" />Sign out</button>
                    </template>
                </Menu>
            </header>
            <div v-if="searching" class="px-4 pb-3 md:hidden"><GlobalSearch /></div>

            <Link
                v-if="can('settings') && agency?.trialDaysLeft !== null && agency?.trialDaysLeft !== undefined"
                :href="route('billing.show')"
                class="no-print mx-4 mb-1 flex items-center gap-2 rounded-xl bg-amber-bg px-4 py-2 text-[12.5px] font-medium text-amber sm:mx-7"
            >
                <Icon name="clock" :size="15" />
                <span class="flex-1"
                    >{{
                        agency.trialDaysLeft === 0
                            ? 'Your free trial ends today.'
                            : `Your free trial ends in ${plural(agency.trialDaysLeft, 'day')}.`
                    }}
                    Choose a plan to keep working.</span
                >
                <Icon name="arrow-right" :size="15" />
            </Link>
            <Link
                v-else-if="can('settings') && agency?.status === 'past_due'"
                :href="route('billing.show')"
                class="no-print mx-4 mb-1 flex items-center gap-2 rounded-xl bg-red-bg px-4 py-2 text-[12.5px] font-medium text-red sm:mx-7"
            >
                <Icon name="alert-circle" :size="15" /><span class="flex-1"
                    >Your last payment did not go through. Pay now to keep your plan.</span
                ><Icon name="arrow-right" :size="15" />
            </Link>

            <main id="content" class="min-w-0 flex-1 px-4 pt-3 pb-16 sm:px-7"><slot /></main>
        </div>
    </div>
    <Notifications v-model:open="bell" />
    <TeamBubble v-if="preferences.bubble && can('teamspace')" />
    <ConfirmBox />
    <PasswordBox />
    <Toasts />
</template>
