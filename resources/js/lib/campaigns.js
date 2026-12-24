/** Names, colours and icons for ad platforms and campaign states. */
export const platforms = {
    facebook: { label: 'Facebook', icon: 'brand-facebook', color: 'var(--s1)', why: 'Families and couples planning a holiday' },
    instagram: { label: 'Instagram', icon: 'brand-instagram', color: 'var(--s5)', why: 'Honeymoons, reels and younger travellers' },
    google: { label: 'Google Ads', icon: 'brand-google', color: 'var(--s2)', why: 'People who already search for a trip' },
    whatsapp: { label: 'WhatsApp', icon: 'brand-whatsapp', color: 'var(--s3)', why: 'People who wrote to you before' },
    email: { label: 'Email', icon: 'mail', color: 'var(--s7)', why: 'Past travellers, at almost no cost' },
    youtube: { label: 'YouTube', icon: 'brand-youtube', color: 'var(--s4)', why: 'Trip films for people still dreaming' },
    linkedin: { label: 'LinkedIn', icon: 'brand-linkedin', color: 'var(--s6)', why: 'Company offsites and group trips' },
    tiktok: { label: 'TikTok', icon: 'brand-tiktok', color: 'var(--s8)', why: 'Short videos for younger travellers' },
    x: { label: 'X (Twitter)', icon: 'brand-x', color: 'var(--s0)', why: 'Quick offers and news' },
    snapchat: { label: 'Snapchat', icon: 'ghost', color: 'var(--s0)', why: 'Offers for a young crowd' },
    pinterest: { label: 'Pinterest', icon: 'brand-pinterest', color: 'var(--s0)', why: 'Ideas for weddings and honeymoons' },
};

export const campaignStatus = {
    draft: { label: 'Draft', tone: 'gray' },
    active: { label: 'Active', tone: 'green' },
    paused: { label: 'Paused', tone: 'amber' },
    completed: { label: 'Finished', tone: 'gray' },
};

/** How a campaign is doing in an ad account. */
export const copyStatus = {
    waiting: { label: 'Being made', tone: 'amber', icon: 'clock' },
    review: { label: 'Being checked', tone: 'amber', icon: 'clock' },
    active: { label: 'Showing', tone: 'green', icon: 'check' },
    paused: { label: 'Paused', tone: 'gray', icon: 'player-pause' },
    refused: { label: 'Not approved', tone: 'red', icon: 'alert-triangle' },
    stopped: { label: 'Not showing', tone: 'red', icon: 'alert-triangle' },
    ended: { label: 'Ended', tone: 'gray', icon: 'flag' },
    failed: { label: 'Not posted', tone: 'red', icon: 'alert-triangle' },
};

/** The connection in Settings that posts each kind of ad. */
export const accountOf = { facebook: 'meta_ads', instagram: 'meta_ads', google: 'google_ads' };

const free = ['whatsapp', 'email'];

/** One budget for each: Facebook and Instagram share an ad account. */
export const budgetsNeeded = (channels) => [...new Set(channels.filter((key) => !free.includes(key)).map((key) => accountOf[key] ?? key))];

/** What a tap on the ad opens. */
export const taps = {
    form: { icon: 'file-text', name: 'A form inside the ad', text: 'Most leads. Name and number are filled in already.' },
    whatsapp: { icon: 'brand-whatsapp', name: 'A WhatsApp chat', text: 'They write to your business number, and the inbox answers.' },
    messenger: { icon: 'brand-messenger', name: 'A Messenger chat', text: 'They write to your Facebook page, and the inbox answers.' },
    page: { icon: 'world', name: 'Your enquiry page', text: 'Fewer leads, but they have read more about you.' },
};

/** The kind of ad that fits a goal. */
export const tapFor = { Leads: 'form', Bookings: 'form', Engagement: 'whatsapp', Traffic: 'page' };

export const templates = {
    package: {
        icon: 'briefcase',
        name: 'Leads for a package',
        text: 'Get enquiries for one trip you sell',
        start: { name: 'Bhutan package, leads', goal: 'Leads', channels: ['facebook', 'instagram'], creative: { cta: 'Get a quote' } },
    },
    search: {
        icon: 'search',
        name: 'People who search',
        text: 'Be there when someone looks for your trip on Google',
        start: { name: 'Bhutan, Google search', goal: 'Leads', channels: ['google'], creative: { cta: 'Get a quote' } },
    },
    season: {
        icon: 'star',
        name: 'Season offer',
        text: 'Holidays, festivals and long weekends',
        start: {
            name: 'Festive season offer',
            goal: 'Bookings',
            channels: ['facebook', 'instagram'],
            creative: { cta: 'Get a quote', tags: ['Season'] },
        },
    },
    retarget: {
        icon: 'repeat',
        name: 'Win them back',
        text: 'People who asked for a quote and went quiet',
        start: {
            name: 'Quoted but not booked',
            goal: 'Engagement',
            channels: ['facebook', 'instagram'],
            audience: { groups: ['quoted', 'quiet'], without: ['next_30'] },
            creative: { cta: 'Contact us', tap: 'whatsapp', tags: ['Retargeting'] },
        },
    },
    lookalike: {
        icon: 'users',
        name: 'More like your best',
        text: 'Find people like those who gave you five stars',
        start: {
            name: 'Like our best travellers',
            goal: 'Leads',
            channels: ['facebook', 'instagram'],
            audience: { alike: ['five_stars'] },
            creative: { cta: 'Get a quote' },
        },
    },
    referral: {
        icon: 'gift',
        name: 'Bring a friend',
        text: 'Ask happy travellers to share',
        start: {
            name: 'Bring a friend',
            goal: 'Leads',
            channels: ['whatsapp', 'email'],
            creative: { cta: 'Learn more', tap: 'page', tags: ['Referral'] },
        },
    },
    local: {
        icon: 'map-pin',
        name: 'People nearby',
        text: 'Be known in your own city',
        start: {
            name: 'People near our office',
            goal: 'Traffic',
            channels: ['google', 'facebook'],
            creative: { cta: 'Contact us', tap: 'page' },
        },
    },
};

export const help = [
    ['What budget should I start with?', '₹500 to ₹800 a day for a week is enough to learn what works. Spend more only on what books.'],
    [
        'Which channel first?',
        'The one that already brings you enquiries. For most Indian agencies that is Facebook and Instagram, then Google search.',
    ],
    ['How long before I judge it?', 'Seven days or 50 leads, whichever comes first. Day two tells you nothing.'],
    ['What makes a travel ad work?', 'A real photo, a real price and a date. Vague ads get cheap clicks and no bookings.'],
];

/** "2.4x" or a dash of words when nothing was spent. */
export const times = (value) => (value === null || value === undefined ? 'No spend' : `${value}x`);
