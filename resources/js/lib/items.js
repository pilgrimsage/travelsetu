import { date, dateTime, plural } from '@/lib/format';

/** Hotel names, car seats and flight times in one short line, from the fields of each kind. */
export function itemLine(item, catalogue) {
    const d = item.details ?? {};
    const parts =
        {
            hotel: [
                d.category,
                d.room_type,
                d.rooms && plural(d.rooms, 'room'),
                d.occupancy,
                d.meal_plan,
                d.check_in && `${date(d.check_in)}${d.check_out ? ` to ${date(d.check_out)}` : ''}`,
            ],
            transport: [
                d.class,
                d.vehicles > 1 && plural(d.vehicles, 'vehicle'),
                d.seats && plural(d.seats, 'seat'),
                d.date && date(d.date),
                d.days && plural(d.days, 'day'),
                d.driver_name && `driver ${d.driver_name}${d.driver_phone ? ` ${d.driver_phone}` : ''}`,
            ],
            guide: [d.language, d.guide_type, d.date && date(d.date), d.days && plural(d.days, 'day'), d.phone],
            train: [
                d.class,
                d.berths && plural(d.berths, 'berth'),
                d.date && date(d.date),
                d.pnr && `PNR ${d.pnr}`,
                d.berth_numbers,
                d.ticket_status,
            ],
            flight: [
                d.class,
                d.seats && plural(d.seats, 'seat'),
                d.departure && dateTime(d.departure),
                d.pnr && `PNR ${d.pnr}`,
                d.baggage,
                d.issued,
            ],
            permit: [
                d.people && plural(d.people, 'person', 'people'),
                d.valid_from && `${date(d.valid_from)}${d.valid_till ? ` to ${date(d.valid_till)}` : ''}`,
                d.documents,
                d.processed_by && `by ${d.processed_by}`,
            ],
            activity: [d.class, d.people && plural(d.people, 'person', 'people'), d.date && date(d.date), d.slot, d.inclusions],
        }[item.kind] ??
        catalogue?.find((k) => k.key === item.kind)?.fields.map((f) => d[f]) ??
        [];

    return parts.filter(Boolean).join(', ');
}

export const itemPlace = ({ details: d = {} }) =>
    d.from || d.to
        ? [d.from, d.to].filter(Boolean).join(' to ')
        : d.pickup || d.drop
          ? [d.pickup, d.drop].filter(Boolean).join(' to ')
          : (d.location ?? d.cities ?? d.country ?? '');

/** Which kind of file belongs to which item. */
export const fileCategory = { hotel: 'hotel', permit: 'permit', flight: 'ticket', train: 'ticket' };
export const categoryNames = {
    ticket: 'Ticket',
    hotel: 'Hotel voucher',
    permit: 'Permit',
    insurance: 'Insurance',
    other: 'Other',
    supplier: 'Supplier paper',
    internal: 'Internal note',
};
