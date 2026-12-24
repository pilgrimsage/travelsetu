import { date, daysUntil, plural } from '@/lib/format';

/** The lists of the payment schedule, in the order people work through them. */
export const lists = {
    overdue: { label: 'Overdue', text: 'past the due date', icon: 'alert-triangle', tone: 'red' },
    awaiting_advance: { label: 'Awaiting advance', text: 'not booked in yet', icon: 'clock', tone: 'amber' },
    balance_due: { label: 'Balance due', text: 'still to come', icon: 'coin', tone: 'blue' },
    settled: { label: 'Settled', text: 'trips with nothing left to pay', icon: 'circle-check', tone: 'green' },
    refund: { label: 'Refunds', text: 'trips refunded or cancelled', icon: 'arrow-back-up', tone: 'purple' },
};

export const invoiceKinds = { advance: 'Advance', balance: 'Balance', full: 'Full payment', extra: 'Extra' };

/** "Due in 4 days", "Due today", "6 days late". */
export function dueText(day) {
    if (!day) return 'No due date';
    const days = daysUntil(day);
    if (days === 0) return 'Due today';

    return days < 0 ? `${plural(-days, 'day')} late` : days > 60 ? `Due ${date(day)}` : `Due in ${plural(days, 'day')}`;
}

/** The same inside a sentence. */
export const dueInText = (day) => dueText(day).replace(/^(Due|No)/, (word) => word.toLowerCase());
