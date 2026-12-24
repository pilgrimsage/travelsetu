/**
 * Small JSON requests that don't change the page, such as search and free
 * slots. Everything that saves goes through Inertia instead.
 */
function token() {
    const cookie = document.cookie.split('; ').find((row) => row.startsWith('XSRF-TOKEN='));

    return cookie ? decodeURIComponent(cookie.slice(11)) : '';
}

async function send(method, url, body, signal) {
    const isForm = body instanceof FormData;
    const response = await fetch(url, {
        method,
        signal,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': token(),
            ...(body && !isForm ? { 'Content-Type': 'application/json' } : {}),
        },
        body: isForm ? body : body ? JSON.stringify(body) : undefined,
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
        const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
        throw Object.assign(new Error(first || data.message || 'Something went wrong. Please try again.'), {
            status: response.status,
            data,
        });
    }

    return data;
}

export const getJson = (url, signal) => send('GET', url, null, signal);
export const postJson = (url, body = {}) => send('POST', url, body);
export const deleteJson = (url) => send('DELETE', url);

/** Send files without leaving the page. */
export function postForm(url, fields) {
    const form = new FormData();
    Object.entries(fields).forEach(([key, value]) => value !== null && value !== undefined && form.append(key, value));

    return send('POST', url, form);
}
