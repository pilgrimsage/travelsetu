/** Names, colours and icons for the codes the server sends. */
export const channels = {
    whatsapp: { label: 'WhatsApp', icon: 'brand-whatsapp', tone: 'green', color: 'var(--s3)' },
    facebook: { label: 'Facebook', icon: 'brand-facebook', tone: 'blue', color: 'var(--s1)' },
    instagram: { label: 'Instagram', icon: 'brand-instagram', tone: 'coral', color: 'var(--s5)' },
    email: { label: 'Email', icon: 'mail', tone: 'gray', color: 'var(--s7)' },
    website: { label: 'Website', icon: 'world', tone: 'purple', color: 'var(--s2)' },
    phone: { label: 'Phone', icon: 'phone', tone: 'amber', color: 'var(--s4)' },
    walk_in: { label: 'Walk-in', icon: 'user', tone: 'gray', color: 'var(--s6)' },
    sms: { label: 'SMS', icon: 'message', tone: 'gray', color: 'var(--s8)' },
    google: { label: 'Google', icon: 'brand-google', tone: 'amber', color: 'var(--s2)' },
};

export const leadStatus = {
    new: { label: 'New', tone: 'gray' },
    info_pending: { label: 'Info pending', tone: 'amber' },
    ready_for_itinerary: { label: 'Ready for itinerary', tone: 'purple' },
    itinerary_sent: { label: 'Itinerary sent', tone: 'blue' },
    negotiating: { label: 'Negotiating', tone: 'coral' },
    won: { label: 'Won', tone: 'green' },
    lost: { label: 'Lost', tone: 'red' },
    dormant: { label: 'Dormant', tone: 'gray' },
};

export const pipelineStage = {
    new: { label: 'New', tone: 'gray' },
    engaged: { label: 'AI engaged', tone: 'purple' },
    quoted: { label: 'Quoted', tone: 'blue' },
    confirmed: { label: 'Confirmed', tone: 'coral' },
    paid: { label: 'Paid', tone: 'green' },
    lost: { label: 'Lost', tone: 'red' },
};

export const tripStatus = {
    awaiting_advance: { label: 'Awaiting advance', tone: 'amber' },
    preparing: { label: 'Preparing', tone: 'blue' },
    ready: { label: 'Ready', tone: 'green' },
    travelling: { label: 'Travelling', tone: 'purple' },
    completed: { label: 'Completed', tone: 'gray' },
    cancelled: { label: 'Cancelled', tone: 'red' },
};

export const itemStatus = {
    pending: { label: 'Pending', tone: 'amber' },
    requested: { label: 'Requested', tone: 'blue' },
    confirmed: { label: 'Booked', tone: 'green' },
    cancelled: { label: 'Cancelled', tone: 'gray' },
};

export const invoiceStatus = {
    draft: { label: 'Draft', tone: 'gray' },
    sent: { label: 'Link sent', tone: 'blue' },
    overdue: { label: 'Overdue', tone: 'red' },
    paid: { label: 'Paid', tone: 'green' },
    cancelled: { label: 'Cancelled', tone: 'gray' },
};

export const documentStatus = {
    missing: { label: 'Not received', tone: 'amber' },
    in_process: { label: 'In process', tone: 'blue' },
    received: { label: 'Received', tone: 'purple' },
    verified: { label: 'Checked', tone: 'green' },
    rejected: { label: 'Rejected', tone: 'red' },
};

/** How far the travel pack of a trip is. */
export const packState = {
    building: { label: 'Collecting', tone: 'amber' },
    ready: { label: 'Ready to send', tone: 'green' },
    blocked: { label: 'Blocked', tone: 'red' },
    delivered: { label: 'Delivered', tone: 'purple' },
};

export const paperIcons = {
    passport: 'id-badge',
    visa: 'file-certificate',
    aadhaar: 'id',
    pan: 'id',
    voter_id: 'id',
    photo: 'photo',
    birth_certificate: 'file-text',
    insurance: 'shield-check',
    other: 'file',
};
export const relations = ['Wife', 'Husband', 'Son', 'Daughter', 'Father', 'Mother', 'Colleague', 'Friend', 'Other'];

export const temperature = {
    hot: { label: 'Hot', tone: 'coral' },
    warm: { label: 'Warm', tone: 'amber' },
    cold: { label: 'Cold', tone: 'blue' },
};

export const labels = {
    b2b: { label: 'B2B', tone: 'purple', icon: 'building' },
    b2c: { label: 'B2C', tone: 'blue', icon: 'user' },
    high_value: { label: 'High value', tone: 'coral', icon: 'diamond' },
    urgent: { label: 'Urgent', tone: 'red', icon: 'flame' },
    repeat: { label: 'Repeat', tone: 'green', icon: 'repeat' },
    // TravelSetu puts these on by itself.
    retarget: { label: 'Went quiet', tone: 'gray', icon: 'clock', isAuto: true },
    referral: { label: 'Sent by a friend', tone: 'green', icon: 'users', isAuto: true },
};

export const itemKinds = {
    hotel: { label: 'Hotel', icon: 'building-skyscraper' },
    transport: { label: 'Transport', icon: 'car' },
    guide: { label: 'Guide', icon: 'flag' },
    train: { label: 'Train', icon: 'ticket' },
    flight: { label: 'Flight', icon: 'plane' },
    permit: { label: 'Permit', icon: 'file-certificate' },
    activity: { label: 'Activity', icon: 'ticket' },
    other: { label: 'Other', icon: 'briefcase' },
};

export const hotelCategories = ['3 Star', '3 Star Premium', '4 Star', '5 Star', 'Resort', 'Homestay', 'Houseboat'];
export const tripTypes = ['Family', 'Honeymoon', 'Private', 'Group tour', 'Corporate', 'Solo'];
export const languages = ['English', 'Hindi', 'Hinglish', 'Bengali', 'Tamil', 'Telugu', 'Marathi', 'Gujarati'];
export const paymentMethods = {
    upi: 'UPI',
    card: 'Card',
    netbanking: 'Net banking',
    wallet: 'Wallet',
    bank_transfer: 'Bank transfer',
    cash: 'Cash',
    cheque: 'Cheque',
    other: 'Other',
};

/** What happened on a lead's timeline. "group" is the filter it falls under. */
export const eventKinds = {
    enquiry: { label: 'Enquiry', icon: 'user-plus', group: 'chats' },
    agreed: { label: 'Agreed', icon: 'thumb-up', group: 'agreed' },
    money: { label: 'Money', icon: 'currency-rupee', group: 'money' },
    sent: { label: 'Sent', icon: 'send', group: 'sent' },
    chat: { label: 'Chat', icon: 'message', group: 'chats' },
    call: { label: 'Call', icon: 'phone', group: 'calls' },
    trip: { label: 'Trip', icon: 'plane', group: 'sent' },
    review: { label: 'Review', icon: 'star', group: 'chats' },
    status: { label: 'Status', icon: 'flag', group: null },
    transfer: { label: 'Handover', icon: 'user-check', group: null },
    step: { label: 'Step', icon: 'checklist', group: null },
    note: { label: 'Note', icon: 'edit', group: null },
};

export const versionStatus = {
    draft: { label: 'Draft', tone: 'gray' },
    sent: { label: 'Sent', tone: 'blue' },
    approved: { label: 'Approved', tone: 'green' },
    replaced: { label: 'Replaced', tone: 'gray' },
};

export const callStage = {
    nudge: 'First reminder',
    follow_up: 'Follow-up',
    ai_call: 'AI call',
    human: 'Personal call',
    after_booking: 'After booking',
    remarketing: 'After-sales',
    requested: 'They asked for a call',
};

export const callOutcome = {
    connected: { label: 'We talked', tone: 'green' },
    no_answer: { label: 'No answer', tone: 'gray' },
    callback: { label: 'Call back later', tone: 'amber' },
    not_interested: { label: 'Not interested', tone: 'red' },
    wrong_number: { label: 'Wrong number', tone: 'red' },
};
