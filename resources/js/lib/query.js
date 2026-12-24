import { router } from '@inertiajs/vue3';

/**
 * Change the address and load what depends on it, so every view can be
 * bookmarked and shared. An empty value takes the key away.
 */
export function setQuery(changes, options = {}) {
    const url = new URL(window.location.href);
    url.searchParams.delete('page');
    for (const [key, value] of Object.entries(changes)) {
        if (value === null || value === undefined || value === '' || value === false) url.searchParams.delete(key);
        else url.searchParams.set(key, value === true ? '1' : value);
    }
    router.get(url.pathname + url.search, {}, { preserveState: true, preserveScroll: true, replace: true, ...options });
}

/** The same address with a few values changed, for links. */
export function withQuery(changes) {
    const url = new URL(window.location.href);
    url.searchParams.delete('page');
    for (const [key, value] of Object.entries(changes)) {
        if (value === null || value === undefined || value === '') url.searchParams.delete(key);
        else url.searchParams.set(key, value);
    }

    return url.pathname + url.search;
}
