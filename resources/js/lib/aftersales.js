import { date, plural } from '@/lib/format';

/** When a rule writes to people, in words. */
export function whenText({ kind, days, months, occasion, date: day, time }) {
    if (kind === 'after_trip') return Number(days) === 0 ? 'The day they get home' : `${plural(Number(days), 'day')} after they get home`;
    if (kind === 'on_day') return occasion ? `On their ${occasion}` : 'On their birthday or anniversary';
    if (kind === 'quiet') return `When quiet for ${plural(Number(months), 'month')}`;

    return day ? `${date(day)} at ${time}` : 'No date yet';
}

export const approvals = {
    approved: { label: 'Approved by WhatsApp', tone: 'green', icon: 'circle-check', text: 'You can send it whenever you like.' },
    waiting: { label: 'WhatsApp is checking it', tone: 'amber', icon: 'clock', text: 'They usually answer within a day.' },
    rejected: { label: 'Refused by WhatsApp', tone: 'red', icon: 'alert-triangle', text: 'Change the wording and send it again.' },
    none: {
        label: 'Not checked yet',
        tone: 'gray',
        icon: 'shield-check',
        text: 'WhatsApp approves the wording before a business may write first.',
    },
};
