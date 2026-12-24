import { addDays } from './format';

/** Icon and colour slot of each entry type. */
export const kinds = {
    trip: { icon: 'plane', tone: 'blue' },
    customers: { icon: 'users', tone: 'purple' },
    enquiries: { icon: 'phone-call', tone: 'coral' },
    employees: { icon: 'user', tone: 'gray' },
    payments: { icon: 'credit-card', tone: 'amber' },
    hotels: { icon: 'building', tone: 'green' },
    transport: { icon: 'car', tone: 'green' },
    tasks: { icon: 'checklist', tone: 'purple' },
};

/** Every date from the first to the last. */
export function daysBetween(first, last) {
    const days = [];
    for (let day = first; day <= last && days.length < 400; day = addDays(day, 1)) days.push(day);

    return days;
}

/** Entries by date. One that lasts several days is under each of them. */
export function byDay(items, first, last) {
    const map = {};
    items.forEach((item) => {
        const from = item.date < first ? first : item.date;
        const to = item.until > last ? last : item.until;
        for (let day = from; day <= to; day = addDays(day, 1)) (map[day] ??= []).push(item);
    });

    return map;
}

/** The months a period touches, each with its blank cells before the 1st (weeks start on Sunday). */
export function monthsBetween(first, last) {
    const months = [];
    for (let month = `${first.slice(0, 7)}-01`; month <= last;) {
        const next = addDays(`${month.slice(0, 7)}-28`, 4).slice(0, 7);
        const end = addDays(`${next}-01`, -1);
        months.push({
            key: month.slice(0, 7),
            first: month,
            days: daysBetween(month, end),
            blanks: new Date(`${month}T00:00:00Z`).getUTCDay(),
        });
        month = `${next}-01`;
    }

    return months;
}
