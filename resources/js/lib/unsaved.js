import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted } from 'vue';

/** Ask before leaving a page that has changes nobody saved. */
export function useUnsaved(isDirty) {
    const onUnload = (event) => isDirty() && event.preventDefault();
    let stop = null;
    onMounted(() => {
        window.addEventListener('beforeunload', onUnload);
        stop = router.on('before', (event) => {
            const { method, only } = event.detail.visit;
            if (method === 'get' && !only.length && isDirty() && !window.confirm('Leave without saving your changes?'))
                event.preventDefault();
        });
    });
    onBeforeUnmount(() => {
        window.removeEventListener('beforeunload', onUnload);
        stop?.();
    });
}
