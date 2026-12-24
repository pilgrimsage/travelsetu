<script setup>
import { linkKinds } from '@/lib/card';

/** The digital card as a visitor sees it. Used on the public page and as a preview. */
defineProps({ card: { type: Object, required: true }, contact: { type: String, default: '#' }, still: Boolean });
defineEmits(['link', 'save']);
</script>

<template>
    <article class="overflow-hidden rounded-3xl bg-card shadow-lg">
        <header class="deep px-6 pt-9 pb-7 text-center">
            <span class="mx-auto flex size-20 items-center justify-center overflow-hidden rounded-2xl bg-white p-2"
                ><img v-if="card.logo" :src="card.logo" :alt="`Logo of ${card.name}`" class="max-h-full max-w-full object-contain" /><span
                    v-else
                    class="font-serif text-[30px] text-g700"
                    >{{ card.name.slice(0, 1) }}</span
                ></span
            >
            <h1 class="mt-4 font-serif text-[30px] leading-tight">{{ card.name }}</h1>
            <p v-if="card.tagline" class="mt-1 text-[14px] text-[#cdeee2]">{{ card.tagline }}</p>
            <p v-if="card.owner_name || card.place" class="mt-1 text-[12.5px] text-[#9fd8c4]">
                {{ [card.owner_name, card.place].filter(Boolean).join(', ') }}
            </p>
            <div class="mt-5 flex flex-wrap justify-center gap-2">
                <a
                    v-if="card.links.some((l) => l.key === 'whatsapp')"
                    :href="card.links.find((l) => l.key === 'whatsapp').href"
                    target="_blank"
                    rel="noopener"
                    class="btn btn-cta"
                    @click="$emit('link', 'whatsapp')"
                    ><Icon name="brand-whatsapp" :size="17" />Chat with us</a
                ><a :href="contact" class="btn bg-white/15 text-white hover:bg-white/25" @click="$emit('save', $event)"
                    ><Icon name="user-plus" :size="17" />Save contact</a
                >
            </div>
        </header>
        <div class="px-5 py-5 sm:px-6">
            <h2 v-if="card.links.length" class="eyebrow mb-2">Find us here</h2>
            <ul v-if="card.links.length" class="mb-6 flex flex-col gap-2">
                <li v-for="link in card.links" :key="link.href">
                    <a
                        :href="link.href"
                        target="_blank"
                        rel="noopener"
                        class="flex items-center gap-3 rounded-2xl border border-line px-3.5 py-3 hover:bg-soft"
                        @click="$emit('link', link.key)"
                        ><span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-g50 text-brand"
                            ><Icon :name="linkKinds[link.key][0]" :size="18" /></span
                        ><span class="min-w-0 flex-1"
                            ><b class="block text-[13.5px]">{{ link.label }}</b
                            ><span class="hint block truncate">{{ link.text }}</span></span
                        ><Icon name="chevron-right" :size="16" class="text-mut"
                    /></a>
                </li>
            </ul>
            <h2 v-if="Object.keys(card.facts).length" class="eyebrow mb-2">Registered business</h2>
            <dl v-if="Object.keys(card.facts).length" class="rows text-[13px]">
                <div v-for="(value, label) in card.facts" :key="label" class="flex justify-between gap-6 py-2">
                    <dt class="shrink-0 text-ink3">{{ label }}</dt>
                    <dd class="text-right font-medium break-words">{{ value }}</dd>
                </div>
            </dl>
            <template v-if="card.documents.length"
                ><h2 class="eyebrow mt-6 mb-2">Documents</h2>
                <ul class="flex flex-col gap-1.5">
                    <li v-for="document in card.documents" :key="document.url">
                        <a :href="document.url" target="_blank" rel="noopener" class="link flex items-center gap-2 text-[13.5px]"
                            ><Icon name="file-certificate" :size="16" />{{ document.name }}</a
                        >
                    </li>
                </ul></template
            >
        </div>
    </article>
</template>
