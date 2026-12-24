import { reactive } from 'vue';

/** Short messages at the bottom of the screen. */
export const notices = reactive([]);
let nextId = 1;

export function notice(text, tone = 'success') {
    const id = nextId++;
    notices.push({ id, text, tone });
    setTimeout(() => dismiss(id), tone === 'error' ? 8000 : 4200);
}

export function dismiss(id) {
    const at = notices.findIndex((n) => n.id === id);
    if (at >= 0) notices.splice(at, 1);
}

/** Put text on the clipboard and say so. */
export async function copy(text, message = 'Copied') {
    try {
        await navigator.clipboard.writeText(text);
        notice(message);

        return true;
    } catch {
        notice('Your browser blocked copying. Select the text and copy it by hand.', 'error');

        return false;
    }
}
