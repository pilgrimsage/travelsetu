import { usePage } from '@inertiajs/vue3';

export const VIEW = 1;
export const MAKE = 2;
export const CHECK = 3;

/** Hides what a role can't use. The server checks the same rights again. */
export const can = (page, level = VIEW) => (usePage().props.auth?.rights?.[page] ?? 0) >= level;

export const allows = (feature) => {
    const features = usePage().props.agency?.features ?? [];

    return features.includes('*') || features.includes(feature);
};
