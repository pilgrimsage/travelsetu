import { usePage } from '@inertiajs/vue3';

const settings = () => usePage().props.agency ?? { currency: 'INR', timezone: 'Asia/Kolkata' };

const cache = new Map();
function formatter(kind, locale, options) {
    const key = kind + locale + JSON.stringify(options);
    if (!cache.has(key)) {
        cache.set(key, new Intl[kind](locale, options));
    }

    return cache.get(key);
}

/** ₹1,25,000. Paise only when there are some. */
export function money(amount, currency) {
    if (amount === null || amount === undefined || amount === '') {
        return '';
    }
    const value = Number(amount);

    return formatter('NumberFormat', 'en-IN', {
        style: 'currency',
        currency: currency || settings().currency,
        minimumFractionDigits: 0,
        maximumFractionDigits: Number.isInteger(value) ? 0 : 2,
    }).format(value);
}

/** Short money for cards and axes: ₹1.2L, ₹3.4Cr. Other currencies use K and M. */
export function shortMoney(amount, currency) {
    const code = currency || settings().currency;
    const value = Number(amount || 0);
    const size = Math.abs(value);
    if (size < 100000 || code !== 'INR') {
        return size < 100000
            ? money(Math.round(value), code)
            : formatter('NumberFormat', 'en', { style: 'currency', currency: code, notation: 'compact', maximumFractionDigits: 1 }).format(
                  value,
              );
    }
    const [unit, name] = size >= 10000000 ? [10000000, 'Cr'] : [100000, 'L'];

    return `${value < 0 ? '-' : ''}₹${(size / unit).toFixed(size / unit >= 100 ? 0 : 1).replace(/\.0$/, '')}${name}`;
}

export function symbol(currency) {
    const parts = formatter('NumberFormat', 'en-IN', { style: 'currency', currency: currency || settings().currency }).formatToParts(0);

    return parts.find((part) => part.type === 'currency')?.value ?? '';
}

export const number = (value) => formatter('NumberFormat', 'en-IN', { maximumFractionDigits: 1 }).format(Number(value || 0));

const isDay = (value) => typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value);

/** Plain dates (2027-01-08) have no time zone. Moments are shown on the agency's clock. */
function moment(value, options) {
    if (!value) {
        return '';
    }
    const date = isDay(value) ? new Date(`${value}T00:00:00Z`) : new Date(value);

    return formatter('DateTimeFormat', 'en-GB', { ...options, timeZone: isDay(value) ? 'UTC' : settings().timezone }).format(date);
}

export const date = (value) => moment(value, { day: 'numeric', month: 'short', year: 'numeric' });
export const shortDate = (value) => moment(value, { day: 'numeric', month: 'short' });
export const longDate = (value) => moment(value, { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
export const weekday = (value) => moment(value, { weekday: 'short' });
export const monthName = (value) => moment(value, { month: 'long', year: 'numeric' });
export const time = (value) => moment(value, { hour: 'numeric', minute: '2-digit', hour12: true }).toUpperCase();
/** A time on the wall, 15:30, as 3:30 PM. */
export function clock(value) {
    const [hour, minute] = String(value ?? '').split(':');

    return minute === undefined ? '' : `${Number(hour) % 12 || 12}:${minute} ${Number(hour) < 12 ? 'AM' : 'PM'}`;
}

/** The year is only written when it is not this year. */
export const dateTime = (value) =>
    value ? `${dayKey(value).slice(0, 4) === today().slice(0, 4) ? shortDate(value) : date(value)}, ${time(value)}` : '';

/** The date on the agency's clock, as 2027-01-08. */
export function dayKey(value) {
    if (!value || isDay(value)) {
        return value || '';
    }

    return formatter('DateTimeFormat', 'en-CA', {
        timeZone: settings().timezone,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
    }).format(new Date(value));
}

/** The value a datetime-local field needs, on the agency's clock. */
export function localInput(value) {
    if (!value) {
        return '';
    }
    const clock = formatter('DateTimeFormat', 'en-GB', {
        timeZone: settings().timezone,
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).format(new Date(value));

    return `${dayKey(value)}T${clock}`;
}

export const today = () => settings().today ?? new Date().toISOString().slice(0, 10);

export function addDays(day, count) {
    const value = new Date(`${day}T00:00:00Z`);
    value.setUTCDate(value.getUTCDate() + count);

    return value.toISOString().slice(0, 10);
}

export const daysUntil = (day) => Math.round((new Date(`${dayKey(day)}T00:00:00Z`) - new Date(`${today()}T00:00:00Z`)) / 86400000);

/** Days up to two months, then months, then years. */
const longAge = (days) =>
    days < 60 ? plural(days, 'day') : days < 700 ? plural(Math.round(days / 30.4), 'month') : plural(Math.round(days / 365), 'year');

/** "5 min ago", "in 3 days", "yesterday". Small letters, because it often stands in the middle of a sentence. */
export function ago(value) {
    if (!value) {
        return '';
    }
    if (isDay(value)) {
        const days = daysUntil(value);
        if (days === 0) return 'today';
        if (days === 1) return 'tomorrow';
        if (days === -1) return 'yesterday';

        return days > 0 ? `in ${longAge(days)}` : `${longAge(-days)} ago`;
    }
    const minutes = Math.round((new Date(value) - Date.now()) / 60000);
    const size = Math.abs(minutes);
    const text =
        size < 1
            ? 'now'
            : size < 60
              ? `${size} min`
              : size < 1440
                ? plural(Math.round(size / 60), 'hour')
                : longAge(Math.round(size / 1440));
    if (text === 'now') return 'just now';

    return minutes > 0 ? `in ${text}` : `${text} ago`;
}

/** Facebook, Instagram and Google Ads. */
export const together = (words) => formatter('ListFormat', 'en-IN', {}).format(words);
export const plural = (count, word, many = `${word}s`) => `${number(count)} ${Math.abs(count) === 1 ? word : many}`;

export const nights = (count) => (count === null || count === undefined ? '' : `${count}N / ${Number(count) + 1}D`);

export function people(adults, children) {
    return [adults ? plural(adults, 'adult') : null, children ? plural(children, 'child', 'children') : null].filter(Boolean).join(', ');
}

export function minutes(count) {
    if (count === null || count === undefined) return '';
    if (count < 1) return 'under a minute';
    if (count < 60) return `${Math.round(count)} min`;

    return count < 1440 ? `${Math.floor(count / 60)} h ${Math.round(count % 60)} min` : plural(Math.round(count / 1440), 'day');
}

export function duration(seconds) {
    return `${Math.floor(seconds / 60)}:${String(Math.round(seconds % 60)).padStart(2, '0')}`;
}

export function fileSize(bytes) {
    if (!bytes) return '';

    return bytes < 1048576 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : `${(bytes / 1048576).toFixed(1)} MB`;
}

export function initials(name) {
    const parts = String(name || '')
        .trim()
        .split(/\s+/);

    return ((parts[0]?.[0] ?? '') + (parts.length > 1 ? parts.at(-1)[0] : '')).toUpperCase();
}
