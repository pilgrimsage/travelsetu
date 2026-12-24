import { date, money, people as peopleWords } from './format';

/** The parts of the text that are filled in from the lead. */
export const blanks = {
    name: '{{FULL_NAME}}',
    dates: '{{TRAVEL_DATES}}',
    people: '{{PAX}}',
    hotel: '{{HOTEL_CATEGORY}}',
    pickup: '{{PICKUP}}',
    drop: '{{DROP}}',
    vehicle: '{{VEHICLE}}',
    price: '{{PRICE_PER_PERSON}}',
};

const round = (amount) => Math.round((amount + Number.EPSILON) * 100) / 100;

/** The same sums as app/Services/Itineraries/ItineraryPricing.php. */
export function priceOf({ base_price: base, discount_type: type, discount_value: value, adults, children }) {
    if (!Number(base)) return { perPerson: null, total: null, off: 0 };
    const off = type === 'percent' ? Math.round((base * Math.min(100, Number(value) || 0)) / 100) : Number(value) || 0;
    const perPerson = Math.max(0, round(base - off));

    return { perPerson, total: round(perPerson * (Number(adults) + Number(children))), off };
}

export const duration = (nights) => `${nights} nights / ${nights + 1} days`;

/** "Morning: walk to the lake" becomes a bold label and its text. */
function line(text) {
    const found = /^([A-Z][\p{L} /&'()]{2,40}):\s*(.+)$/u.exec(text);

    return found ? { label: found[1], text: found[2], is_tip: /^(tips?|notes?)$/i.test(found[1]) } : { label: null, text, is_tip: false };
}

/**
 * An itinerary ready to be drawn. app/Services/Itineraries/ItineraryDocument.php
 * builds the same shape for the shared page and the files. Change both together.
 */
export function buildDocument(draft, desk, { isPlan = false, validUntil = null } = {}) {
    const { content, options } = draft;
    const fields = options.fields ?? {};
    const sections = Object.fromEntries(Object.keys(desk.sections).map((key) => [key, options.sections?.[key] ?? true]));
    const trip = content.trip ?? {};
    const nights = Math.max(0, content.days.length - 1);
    const url = (path) => (path ? desk.photoBase.replace(/\/$/, '') + '/' + path : null);
    const on = (field, value) => (!isPlan && (fields[field] ?? true) && value ? String(value) : blanks[field]);
    const words = {
        [blanks.name]: on('name', trip.name),
        [blanks.dates]: on('dates', trip.travel_date && date(trip.travel_date)),
        [blanks.people]: on('people', peopleWords(draft.adults, draft.children)),
        [blanks.hotel]: on('hotel', trip.hotel),
        [blanks.pickup]: on('pickup', trip.pickup),
        [blanks.drop]: on('drop', trip.drop),
        [blanks.vehicle]: on('vehicle', trip.vehicle),
    };
    const fill = (text) => String(text ?? '').replace(/\{\{[A-Z_]+\}\}/g, (blank) => words[blank] ?? blank);
    const columns = [...new Set((content.hotels ?? []).flatMap((hotel) => Object.keys(hotel.options ?? {})))];

    const sum = priceOf(draft);
    const show = fields.price ?? true;
    const cheaper = draft.show_original_price && sum.perPerson !== null && sum.perPerson < draft.base_price;
    const count = Number(draft.adults) + Number(draft.children);

    return {
        design: options.design ?? 'journal',
        sections,
        title: fill(content.title),
        route: fill(content.route),
        duration: duration(nights),
        cover: url(content.cover),
        prepared_for: words[blanks.name],
        travel_date: words[blanks.dates],
        people: words[blanks.people],
        overview: [
            { label: 'Duration', value: duration(nights) },
            { label: 'Start point', value: words[blanks.pickup] },
            { label: 'End point', value: words[blanks.drop] },
            { label: 'Hotel category', value: words[blanks.hotel] },
            { label: 'Travellers', value: words[blanks.people] },
            { label: 'Vehicle', value: words[blanks.vehicle] },
        ],
        about: fill(content.about),
        highlights: (content.highlights ?? []).map((row) => ({ title: fill(row.title), text: fill(row.text) })),
        days: content.days.map((day, i) => ({
            number: i + 1,
            title: fill(day.title),
            drive: fill(day.drive),
            lines: (day.lines ?? []).filter((text) => text?.trim()).map((text) => line(fill(text))),
            photo: url(day.photo),
        })),
        hotels: {
            columns,
            rows: (content.hotels ?? []).map((hotel) => ({
                town: hotel.town,
                nights: hotel.nights,
                cells: columns.map((column) => hotel.options?.[column] ?? ''),
            })),
        },
        included: (content.included ?? []).map(fill),
        excluded: [...(content.excluded ?? []).map(fill), ...(desk.tcs ? [desk.tcs] : [])],
        tcs: desk.tcs,
        notes: (content.notes ?? []).map(fill),
        price: {
            show: isPlan ? true : show,
            per_person: isPlan || !show ? blanks.price : sum.perPerson ? money(sum.perPerson, draft.currency) : 'Price on request',
            total: !isPlan && show && sum.total ? money(sum.total, draft.currency) : null,
            was: !isPlan && show && cheaper ? money(draft.base_price, draft.currency) : null,
            saving: !isPlan && show && cheaper ? money(round((draft.base_price - sum.perPerson) * count), draft.currency) : null,
            people: count,
            valid_until: validUntil ? date(validUntil) : null,
        },
        closing: content.closing || 'Thank you for planning your trip with us.',
        footer: { text: desk.footer, every_page: options.footer_every_page ?? true, page_numbers: options.page_numbers ?? true },
        agency: desk.agency,
    };
}

/** A copy that can be changed without touching the page's own data. */
export const copyOf = (value) => JSON.parse(JSON.stringify(value));

/** Every list the editor needs, so a half-filled plan can still be edited. */
export const completeContent = (content) => ({
    title: '',
    route: '',
    about: '',
    closing: '',
    cover: null,
    highlights: [],
    hotels: [],
    included: [],
    excluded: [],
    notes: [],
    trip: {},
    ...copyOf(content),
    days: (content.days ?? []).map((day) => ({ title: '', drive: '', photo: null, ...day, lines: [...(day.lines ?? [])] })),
});
