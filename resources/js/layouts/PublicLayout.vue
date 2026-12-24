<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import Toasts from '@/components/ui/Toasts.vue';
import { notice } from '@/lib/notice';

/** The frame around every page a traveller opens: who the agency is and how to reach it. */
defineProps({ width: { type: String, default: '600px' }, preview: { type: String, default: '' }, plain: Boolean });

const page = usePage();
const agency = computed(() => page.props.agency);
const phone = computed(() => agency.value.phone?.replace(/[^\d+]/g, ''));
const site = computed(() => agency.value.website?.replace(/^https?:\/\/(www\.)?|\/$/g, ''));

watch(
    () => page.props.flash,
    (flash) => {
        if (flash?.success) notice(flash.success);
        if (flash?.error) notice(flash.error, 'error');
    },
    { immediate: true },
);

// Inside the agency's own website the page shows no header and tells the website how tall it is.
const isEmbedded = new URLSearchParams(location.search).get('embed') === '1';
const body = ref(null);
let observer = null;
onMounted(() => {
    if (!isEmbedded || window.parent === window) return;
    document.body.style.background = 'transparent';
    observer = new ResizeObserver(() =>
        window.parent.postMessage({ travelsetuHeight: Math.ceil(body.value.getBoundingClientRect().height) }, '*'),
    );
    observer.observe(body.value);
});
onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
    <Head :title="page.props.meta?.title" />
    <div ref="body" class="flex flex-col" :class="{ 'min-h-dvh': !isEmbedded }">
        <p
            v-if="preview"
            class="flex items-center justify-center gap-2 bg-amber-bg px-4 py-2 text-center text-[12.5px] font-medium text-amber"
        >
            <Icon name="eye" :size="15" class="shrink-0" />{{ preview }}
        </p>
        <header v-if="!isEmbedded && !plain" class="border-b border-line bg-card">
            <div class="mx-auto flex items-center gap-3 px-4 py-3 sm:px-6" :style="{ maxWidth: `calc(${width} + 48px)` }">
                <img v-if="agency.logo" :src="agency.logo" :alt="agency.name" class="h-10 max-w-[170px] object-contain object-left" />
                <template v-else
                    ><span
                        class="deep flex size-10 shrink-0 items-center justify-center rounded-xl font-serif text-[20px]"
                        aria-hidden="true"
                        >{{ agency.name.slice(0, 1) }}</span
                    ><span class="min-w-0 truncate font-serif text-[21px]">{{ agency.name }}</span></template
                >
                <nav class="ml-auto flex shrink-0 gap-2" aria-label="Contact the agency">
                    <a
                        v-if="agency.whatsapp"
                        :href="agency.whatsapp"
                        target="_blank"
                        rel="noopener"
                        class="btn btn-soft max-sm:size-10 max-sm:p-0"
                        aria-label="Chat on WhatsApp"
                        ><Icon name="brand-whatsapp" :size="18" /><span class="max-sm:hidden">Chat</span></a
                    >
                    <a
                        v-if="phone"
                        :href="`tel:${phone}`"
                        class="btn btn-ghost max-sm:size-10 max-sm:p-0"
                        :aria-label="`Call ${agency.phone}`"
                        ><Icon name="phone" :size="17" /><span class="max-sm:hidden">Call</span></a
                    >
                </nav>
            </div>
        </header>
        <main
            class="mx-auto w-full flex-1 text-[14.5px]"
            :class="isEmbedded ? 'p-1' : 'px-4 py-6 sm:px-6 sm:py-9'"
            :style="{ maxWidth: `calc(${width} + 48px)` }"
        >
            <slot />
        </main>
        <footer class="px-4 pt-2 pb-8 text-center text-[12.5px] text-ink3" :class="{ '!pb-2': isEmbedded }">
            <p v-if="!isEmbedded && !plain">
                {{ agency.name }}<template v-if="agency.phone">, {{ agency.phone }}</template
                ><template v-if="agency.email"
                    >, <a :href="`mailto:${agency.email}`" class="link">{{ agency.email }}</a></template
                ><template v-if="site"
                    >, <a :href="agency.website" target="_blank" rel="noopener" class="link">{{ site }}</a></template
                >
            </p>
            <p v-if="agency.badge" class="mt-1"><a href="/" target="_blank" class="text-mut hover:text-brand">Made with TravelSetu</a></p>
        </footer>
        <slot name="bar" />
    </div>
    <Toasts />
</template>
