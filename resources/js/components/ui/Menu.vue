<script setup>
import { nextTick, onBeforeUnmount, ref } from 'vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    align: { type: String, default: 'right' },
    width: { type: String, default: '220px' },
    label: { type: String, default: 'More' },
});
const open = ref(false);
const trigger = ref(null);
const panel = ref(null);
const place = ref({});
let openedAt = 0;

function position() {
    const from = trigger.value.getBoundingClientRect();
    const wide = parseInt(props.width) || 220;
    const left = props.align === 'right' ? from.right - wide : from.left;
    const below = window.innerHeight - from.bottom;
    place.value = {
        width: props.width,
        left: `${Math.max(8, Math.min(left, window.innerWidth - wide - 8))}px`,
        ...(below < 260 && from.top > below ? { bottom: `${window.innerHeight - from.top + 6}px` } : { top: `${from.bottom + 6}px` }),
    };
}

async function toggle() {
    if (open.value) return close();
    position();
    openedAt = window.scrollY;
    open.value = true;
    await nextTick();
    panel.value?.querySelector('a,button,input')?.focus({ preventScroll: true });
    setTimeout(() => document.addEventListener('click', onOutside));
    window.addEventListener('scroll', onScroll, true);
}

function close() {
    open.value = false;
    document.removeEventListener('click', onOutside);
    window.removeEventListener('scroll', onScroll, true);
}

/** Picking something closes the menu. Items with data-stay keep it open. */
const onPick = (event) => event.target.closest('.item') && !event.target.closest('[data-stay]') && close();
const onOutside = (event) => !panel.value?.contains(event.target) && close();
const onScroll = (event) => {
    const isPage = event.target === document;
    if (isPage ? Math.abs(window.scrollY - openedAt) > 4 : !panel.value?.contains(event.target)) close();
};

function onKey(event) {
    if (event.key === 'Escape') {
        close();
        trigger.value?.querySelector('button')?.focus();
    }
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        const items = [...panel.value.querySelectorAll('a,button:not(:disabled)')];
        const at = items.indexOf(document.activeElement);
        items[(at + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length]?.focus();
    }
}
onBeforeUnmount(close);
defineExpose({ close });
</script>

<template>
    <span ref="trigger" class="inline-flex" v-bind="$attrs" @keydown.escape="close">
        <slot name="trigger" :toggle="toggle" :open="open">
            <button
                type="button"
                class="btn btn-ghost btn-icon"
                :aria-label="label"
                aria-haspopup="menu"
                :aria-expanded="open"
                @click.stop="toggle"
            >
                <Icon name="dots-vertical" />
            </button>
        </slot>
    </span>
    <Teleport to="body">
        <Transition name="pop">
            <div
                v-if="open"
                ref="panel"
                class="menu-panel fixed z-[60] max-h-[70vh] overflow-y-auto rounded-2xl bg-card p-1.5 shadow-lg ring-1 ring-line"
                :style="place"
                role="menu"
                @keydown="onKey"
                @click="onPick"
            >
                <slot :close="close" />
            </div>
        </Transition>
    </Teleport>
</template>

<style>
.menu-panel .item {
    display: flex;
    width: 100%;
    align-items: center;
    gap: 10px;
    padding: 8px 11px;
    border-radius: 10px;
    font-size: 13px;
    text-align: left;
    color: var(--ink2);
}
.menu-panel .item:hover,
.menu-panel .item:focus-visible {
    background: var(--soft);
    color: var(--ink);
    outline: none;
}
.menu-panel .item.danger {
    color: var(--red);
}
.menu-panel .item.on {
    background: var(--g50);
    color: var(--brand);
    font-weight: 600;
}
.menu-panel hr {
    margin: 6px 4px;
    border-color: var(--line);
}
</style>
