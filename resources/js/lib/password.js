import { reactive } from 'vue';
import { getJson, postJson } from '@/lib/http';

/** One shared "type your password again" box, drawn by the layout. */
export const gate = reactive({ open: false, busy: false, error: '', resolve: null });

/** Ask before a risky change, unless the person did so a short while ago. */
export async function confirmPassword() {
    if ((await getJson(route('password.confirmation'))).confirmed) return true;

    return new Promise((resolve) => Object.assign(gate, { open: true, error: '', resolve }));
}

export async function tryPassword(password) {
    gate.busy = true;
    gate.error = '';
    try {
        await postJson(route('password.confirm.store'), { password });
        close(true);
    } catch (error) {
        gate.error = error.status === 422 ? 'This is not your current password.' : error.message;
    }
    gate.busy = false;
}

export function close(value) {
    gate.open = false;
    gate.resolve?.(value);
}
