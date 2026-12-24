import { number, shortMoney } from '@/lib/format';

export const tabs = {
    overview: ['Overview', 'layout-dashboard'],
    customers: ['Customers', 'users'],
    sales: ['Sales', 'chart-bar'],
    leads: ['Leads', 'speakerphone'],
    team: ['Team', 'user'],
    profit: ['Profit and loss', 'trending-up'],
    custom: ['Your reports', 'report'],
    everyone: ['Full list', 'table'],
};

export const priorities = {
    hot: { label: 'Hot', icon: 'flame', tone: 'coral' },
    warm: { label: 'Warm', icon: 'flame', tone: 'amber' },
    cold: { label: 'Cold', icon: 'snowflake', tone: 'blue' },
    won: { label: 'Converted', icon: 'circle-check', tone: 'green' },
};

export const risks = {
    due: { label: 'Due today', icon: 'calendar-event', tone: 'green' },
    overdue: { label: 'Overdue', icon: 'alarm', tone: 'red' },
    no_response: { label: 'No response', icon: 'message-off', tone: 'amber' },
    missed: { label: 'Missed', icon: 'circle-x', tone: 'gray' },
};

/** `now` numbers say how things stand today, so they have no earlier period to compare with. */
export const metrics = {
    leads: { label: 'Leads', format: number, leads: {} },
    sales: { label: 'Bookings', format: number, leads: { priority: 'won' } },
    revenue: { label: 'Revenue', format: shortMoney, leads: { priority: 'won' } },
    conversion: { label: 'Conversion', format: (value) => (value === null ? 'None yet' : `${value}%`), leads: { priority: 'won' } },
    average: { label: 'Average booking', format: (value) => (value === null ? 'None yet' : shortMoney(value)), leads: { priority: 'won' } },
    due: { label: 'Payments due', format: shortMoney, now: true, page: ['payments', 'payments.index'] },
    hot: { label: 'Hot leads', format: number, now: true, leads: { priority: 'hot' } },
    overdue: { label: 'Overdue follow-ups', format: number, now: true, leads: { risk: 'overdue' } },
};

export const columns = {
    name: 'Customer',
    ref: 'Reference',
    destination: 'Destination',
    priority: 'Priority',
    status: 'Status',
    pipeline: 'Pipeline',
    booking: 'Booking',
    documents: 'Documents',
    payment: 'Payment',
    owner: 'Owner',
    value: 'Value',
    next: 'Next action',
    follow_up: 'Next follow-up',
    source: 'Source',
    phone: 'Phone',
    email: 'Email',
    created: 'Enquiry date',
};
/** Columns the server can sort on. */
export const sortable = ['name', 'destination', 'priority', 'status', 'pipeline', 'owner', 'value', 'follow_up', 'source', 'created'];
export const usual = ['name', 'destination', 'priority', 'status', 'booking', 'owner', 'value', 'next'];

const period = (range) => (range.key === 'custom' ? { range: 'custom', from: range.from, to: range.to } : { range: range.key });

/** The period and filters of a report as address values. */
export const scope = ({ range, filters }) => ({ ...period(range), ...filters });

/** The leads behind a number, under the filters in use. */
export const behind = (report, extra = {}) => route('reports.leads', { ...scope(report), ...extra });
