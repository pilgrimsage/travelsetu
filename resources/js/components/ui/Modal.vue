<script>
// Boxes can open on top of each other. Only the top one answers the keyboard.
const stack = [];
</script>

<script setup>
import { nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';

const props = defineProps({
    title: { type: String, default: '' },
    sub: { type: String, default: '' },
    width: { type: String, default: '520px' },
    side: Boolean,
});
const open = defineModel('open', { type: Boolean, default: false });
const box = ref(null);
const titleId = useId();
let before = null;

const focusable = () => [
    ...(box.value?.querySelectorAll(
        'a[href],button:not([disabled]),input:not([disabled]):not([type=hidden]):not([type=file]),select:not([disabled]),textarea:not([disabled]),[tabindex="0"]',
    ) ?? []),
];

function onKey(event) {
    if (stack.at(-1) !== titleId) return;
    if (event.key === 'Escape') {
        event.stopPropagation();
        open.value = false;
    }
    // Keep the Tab key inside the box.
    if (event.key === 'Tab') {
        const items = focusable();
        if (!items.length) return;
        const [first, last] = [items[0], items.at(-1)];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }
}

function release() {
    const at = stack.indexOf(titleId);
    if (at < 0) return;
    stack.splice(at, 1);
    document.removeEventListener('keydown', onKey);
    if (!stack.length) document.documentElement.style.overflow = '';
}

watch(
    open,
    async (isOpen) => {
        if (isOpen) {
            before = document.activeElement;
            stack.push(titleId);
            document.addEventListener('keydown', onKey);
            document.documentElement.style.overflow = 'hidden';
            await nextTick();
            // A form starts in its first field. A side panel is mostly read, so it takes the focus itself.
            const field = props.side
                ? null
                : box.value?.querySelector('input:not([type=hidden]):not([type=file]):not([disabled]),select,textarea');
            (box.value?.querySelector('[autofocus]') ?? field ?? box.value)?.focus({ preventScroll: true });
        } else {
            release();
            before?.focus?.({ preventScroll: true });
        }
    },
    { immediate: true },
);
onBeforeUnmount(release);
</script>

<template>
    <Teleport to="body">
        <Transition name="fade">
            <div v-if="open" class="fixed inset-0 z-50 bg-[#062b22]/45" @click="open = false" />
        </Transition>
        <Transition :name="side ? 'slide' : 'fade'">
            <div
                v-if="open"
                class="pointer-events-none fixed inset-0 z-50 flex"
                :class="side ? 'justify-end' : 'items-end justify-center sm:items-center sm:p-5'"
            >
                <section
                    ref="box"
                    role="dialog"
                    aria-modal="true"
                    :aria-labelledby="titleId"
                    tabindex="-1"
                    class="pointer-events-auto flex w-full flex-col bg-card shadow-lg outline-none"
                    :class="side ? 'h-full overflow-hidden' : 'max-h-[92dvh] overflow-hidden rounded-t-3xl sm:rounded-3xl'"
                    :style="{ maxWidth: width }"
                >
                    <header class="flex items-start gap-3 px-5 py-4 sm:px-6" :class="side ? 'deep' : 'border-b border-line'">
                        <div class="min-w-0 flex-1">
                            <h2 :id="titleId" class="font-serif text-[22px] leading-tight">{{ title }}</h2>
                            <p v-if="sub" class="mt-0.5 text-[12.5px]" :class="side ? 'text-[#b6e7d5]' : 'text-ink3'">{{ sub }}</p>
                        </div>
                        <slot name="head" />
                        <button
                            type="button"
                            class="btn btn-icon"
                            :class="side ? 'bg-white/15 text-white' : 'btn-ghost'"
                            aria-label="Close"
                            @click="open = false"
                        >
                            <Icon name="x" />
                        </button>
                    </header>
                    <div class="scroll-thin min-h-0 flex-1 overflow-y-auto px-5 py-5 sm:px-6"><slot /></div>
                    <footer
                        v-if="$slots.foot"
                        class="flex flex-wrap items-center justify-end gap-2 border-t border-line px-5 py-3.5 sm:px-6"
                    >
                        <slot name="foot" />
                    </footer>
                </section>
            </div>
        </Transition>
    </Teleport>
</template>
