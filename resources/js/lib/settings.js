import { useForm } from '@inertiajs/vue3';
import { toRaw } from 'vue';

const clone = (value) => JSON.parse(JSON.stringify(toRaw(value) ?? null));

/** The form behind one settings card. "error('opens_at')" reads its message. */
export function useSection(section, values) {
    const form = useForm({ section, values: clone(values) });
    const save = () => form.patch(route('settings.update'), { preserveScroll: true, onSuccess: () => form.defaults(clone(form.data())) });
    const error = (key) =>
        form.errors[`values.${key}`] ?? Object.entries(form.errors).find(([name]) => name.startsWith(`values.${key}.`))?.[1] ?? '';

    return { form, save, error };
}
