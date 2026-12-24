/** What each built-in step means, and the page where its work is done. */
export const steps = {
    ad: {
        text: 'Every ad, reel and referral that brought someone to you.',
        page: 'marketing',
        route: 'marketing.index',
        action: 'Open Marketing',
    },
    enquiry: {
        text: 'A traveller has written to you. The clock starts here, and a fast reply wins the booking.',
        page: 'leads',
        route: 'leads.index',
        action: 'Open Leads',
    },
    qualified: {
        text: 'Dates, people and budget are known, so a real price can be made.',
        page: 'leads',
        route: 'leads.index',
        action: 'Open Leads',
    },
    itinerary: {
        text: 'A plan with a price has gone out, made only from your approved rates.',
        page: 'itineraries',
        route: 'itineraries.index',
        action: 'Open Itineraries',
    },
    advance: {
        text: 'The advance is in. The booking is real and rooms can be held.',
        page: 'payments',
        route: 'payments.index',
        action: 'Open Payments',
    },
    dates: { text: 'The travel dates are fixed with the traveller.', page: 'calendar', route: 'calendar', action: 'Open Calendar' },
    suppliers: {
        text: 'Every hotel, cab, permit and flight of the trip is confirmed.',
        page: 'bookings',
        route: 'bookings.index',
        action: 'Open Bookings',
    },
    confirmation: {
        text: 'The booking voucher is made and goes to the traveller.',
        page: 'payments',
        route: 'payments.index',
        action: 'Open Payments',
    },
    login: {
        text: 'The traveller opened their trip page and can ask for changes there.',
        page: 'documents',
        route: 'documents.index',
        action: 'Open Documents',
    },
    signed: {
        text: 'The traveller approved the final plan with a one-time code.',
        page: 'documents',
        route: 'documents.index',
        action: 'Open Documents',
    },
    balance: { text: 'Everything is paid before departure.', page: 'payments', route: 'payments.index', action: 'Open Payments' },
    travel: {
        text: 'They are on tour or back home. Help is one message away while they travel.',
        page: 'bookings',
        route: 'bookings.index',
        action: 'Open Bookings',
    },
    nudge: {
        text: 'No answer after a few hours, so a friendly reminder goes out on the same channel.',
        page: 'pipeline',
        route: 'pipeline',
        action: 'Open Pipeline',
    },
    follow_up: {
        text: 'Still quiet. The next reminders go out after one, three and seven days, then they stop.',
        page: 'pipeline',
        route: 'pipeline',
        action: 'Open Pipeline',
    },
    ai_call: {
        text: 'AI calls them, after asking if it may record. Every call is summed up.',
        page: 'calls',
        route: 'calls.index',
        action: 'Open Call Assist',
    },
    human: {
        text: 'Someone in the team calls. This is where warm leads are saved.',
        page: 'calls',
        route: 'calls.index',
        action: 'Open Call Assist',
    },
    feedback: {
        text: 'Two days after they return you ask how it was, while it is still fresh.',
        page: 'feedback',
        route: 'feedback',
        action: 'Open Feedback',
    },
    remarketing: {
        text: 'Past travellers get wishes and season offers, never more than your limit.',
        page: 'aftersales',
        route: 'aftersales.index',
        action: 'Open After-sales',
    },
    referral: {
        text: 'Happy travellers bring friends. These leads cost nothing.',
        page: 'customers',
        route: 'customers.index',
        action: 'Open Customers',
    },
};

export const lanes = {
    win: { title: 'Find and win them', tone: 'blue', box: 'bg-soft', gate: ['selector', 'Do they book?', 'The journey splits here'] },
    yes: { title: 'Yes: deliver the trip', tone: 'green', box: 'bg-g50', gate: null },
    loop: {
        title: 'Then bring them back',
        tone: 'purple',
        box: 'bg-purple-bg',
        gate: ['repeat', 'Back to enquiry', 'A repeat trip costs nothing to win'],
    },
    no: {
        title: 'Not yet: stay in touch',
        tone: 'coral',
        box: 'bg-coral-bg',
        gate: ['arrow-up-right', 'Won back?', 'They go on to the advance'],
    },
};
