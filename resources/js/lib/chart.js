import { onBeforeUnmount, onMounted, ref } from 'vue';

/** Round axis steps, such as 0, 5, 10, 15. */
export function ticks(max, count = 4) {
    if (max <= 0) return [0, 1];
    if (Number.isInteger(max) && max <= count) return Array.from({ length: max + 1 }, (_, i) => i);
    const raw = max / count;
    const size = 10 ** Math.floor(Math.log10(raw));
    const step = [1, 2, 2.5, 5, 10].map((n) => n * size).find((n) => n >= raw && (max > 4 ? Number.isInteger(n) : true)) ?? size * 10;
    const list = [];
    for (let at = 0; at < max + step; at += step) list.push(Math.round(at * 100) / 100);

    return list;
}

/** Keeps the largest few and folds the rest into "Other". */
export function foldSmall(items, keep = 5) {
    const sorted = [...items].filter((item) => item.value > 0).sort((a, b) => b.value - a.value);
    if (sorted.length <= keep + 1) return sorted;

    return [
        ...sorted.slice(0, keep),
        { label: 'Other', value: sorted.slice(keep).reduce((sum, item) => sum + item.value, 0), color: 'var(--s0)' },
    ];
}

/** The drawn width of an element, so text in a chart never stretches. */
export function useWidth() {
    const box = ref(null);
    const width = ref(600);
    let watcher = null;
    onMounted(() => {
        watcher = new ResizeObserver(([entry]) => (width.value = Math.max(200, entry.contentRect.width)));
        if (box.value) watcher.observe(box.value);
    });
    onBeforeUnmount(() => watcher?.disconnect());

    return { box, width };
}
