<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import ConnectionCard from '@/components/settings/ConnectionCard.vue';
import Badge from '@/components/ui/Badge.vue';
import Toggle from '@/components/ui/Toggle.vue';
import { platforms as looks } from '@/lib/campaigns';
import { ago, number, plural } from '@/lib/format';

const props = defineProps({ desk: { type: Object, required: true }, checks: Boolean });
const isOn = (platform) => platform.status !== 'disconnected';
const on = computed(() => props.desk.platforms.filter(isOn).length);
const isChannel = (platform) => ['whatsapp', 'email'].includes(platform.provider);
const visit = { preserveScroll: true, preserveState: true };
const flip = (platform, value) =>
    router.visit(route(value ? 'settings.integrations.connect' : 'settings.integrations.disconnect', platform.id), {
        method: value ? 'post' : 'delete',
        data: value ? { practise: true } : {},
        ...visit,
    });
const sendGroups = (card, value) => router.patch(route('settings.integrations.groups', card.id), { on: value }, visit);
const listStatus = {
    waiting: { label: 'Being matched', tone: 'amber' },
    ready: { label: 'Ready', tone: 'green' },
    small: { label: 'Too small', tone: 'gray' },
    failed: { label: 'Not sent', tone: 'red' },
};
</script>

<template>
    <div class="mb-3 grid items-start gap-3 lg:grid-cols-2">
        <ConnectionCard v-for="card in desk.accounts" :key="card.id" :card="card" :disabled="!checks">
            <template v-if="card.account">
                <dl class="mt-3 flex flex-col gap-1.5 text-[12.5px]">
                    <div v-if="card.account.name" class="flex justify-between gap-3">
                        <dt class="text-ink3">Account</dt>
                        <dd class="truncate font-medium">{{ card.account.name }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-ink3">Campaigns that are on</dt>
                        <dd class="font-medium">{{ number(card.account.campaigns) }}</dd>
                    </div>
                    <div class="flex justify-between gap-3">
                        <dt class="text-ink3">Last look</dt>
                        <dd class="font-medium">{{ card.account.looked_at ? ago(card.account.looked_at) : 'Within half an hour' }}</dd>
                    </div>
                </dl>
                <div class="mt-3 border-t border-line pt-3">
                    <Toggle
                        :model-value="card.account.sends_groups"
                        :disabled="!checks || card.status === 'error'"
                        label="Keep my groups of travellers there"
                        :text="`So an ad can be shown to people who went quiet, or hidden from those who have booked. Emails and phone numbers are turned into codes first. Switch it on only if your privacy page says that you use them for ads.`"
                        @update:model-value="(value) => sendGroups(card, value)"
                    />
                    <ul v-if="card.account.groups.length" class="rows mt-2 text-[12.5px]">
                        <li v-for="group in card.account.groups" :key="group.key">
                            <span class="min-w-0"
                                ><b class="block font-medium">{{ group.name }}</b
                                ><span class="hint">{{
                                    [
                                        plural(group.people, 'person', 'people'),
                                        ...group.lists.filter((list) => list.note).map((list) => list.note),
                                    ].join('. ')
                                }}</span></span
                            >
                            <span class="flex shrink-0 flex-wrap justify-end gap-1">
                                <Badge v-for="list in group.lists" :key="list.kind" :tone="listStatus[list.status].tone">{{
                                    list.kind === 'alike'
                                        ? `People like them: ${listStatus[list.status].label.toLowerCase()}`
                                        : listStatus[list.status].label
                                }}</Badge>
                                <span v-if="!group.lists.length" class="hint">Nobody yet</span>
                            </span>
                        </li>
                    </ul>
                </div>
            </template>
        </ConnectionCard>
    </div>
    <section class="card">
        <div class="mb-1 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="h3">Other places you advertise</h2>
            <span class="hint">{{ on }} of {{ plural(desk.platforms.length, 'platform') }} on</span>
        </div>
        <p class="sub">
            Turn on testing for manual tracking, or leave it off to skip. These providers have no production API connection. You post these
            ads yourself and type in what they cost. Their leads still come in here, by the link of the campaign or by the address in
            <Link :href="route('settings.show', 'ads')" class="link">Settings, New leads</Link>.
        </p>
        <ul class="mt-3 grid gap-x-8 lg:grid-cols-2">
            <li v-for="platform in desk.platforms" :key="platform.key" class="flex items-center gap-3 border-t border-line py-3">
                <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-soft text-ink2"
                    ><Icon :name="looks[platform.key].icon" :size="18"
                /></span>
                <span class="min-w-0 flex-1"
                    ><b class="block text-[13px]">{{ platform.label }}</b
                    ><span class="hint block truncate">{{ looks[platform.key].why }}</span></span
                >
                <Link v-if="isChannel(platform)" :href="route('settings.show', 'connections')" class="btn btn-ghost btn-sm">{{
                    isOn(platform) ? 'Connected' : 'Connect'
                }}</Link>
                <Toggle
                    v-else
                    bare
                    :model-value="isOn(platform)"
                    :label="platform.label"
                    :disabled="!checks"
                    @update:model-value="(value) => flip(platform, value)"
                />
            </li>
        </ul>
        <p class="hint mt-3 border-t border-line pt-3">Your campaigns are kept when you switch a platform off.</p>
    </section>
</template>
