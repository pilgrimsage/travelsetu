/** Icon and example for each kind of link on the digital card. */
export const linkKinds = {
    website: ['world', 'https://youragency.in'],
    whatsapp: ['brand-whatsapp', '+91 90000 00000'],
    phone: ['phone', '+91 90000 00000'],
    email: ['mail', 'hello@youragency.in'],
    instagram: ['brand-instagram', 'https://instagram.com/youragency'],
    facebook: ['brand-facebook', 'https://facebook.com/youragency'],
    google: ['brand-google', 'https://g.page/youragency/review'],
    youtube: ['brand-youtube', 'https://youtube.com/@youragency'],
    linkedin: ['brand-linkedin', 'https://linkedin.com/company/youragency'],
    x: ['brand-x', 'https://x.com/youragency'],
    pinterest: ['brand-pinterest', 'https://pinterest.com/youragency'],
    other: ['link', 'https://'],
};

const hosts = [
    [/(^|\.)instagram\.com$/, 'instagram'],
    [/(^|\.)(facebook\.com|fb\.com|fb\.me)$/, 'facebook'],
    [/(^|\.)(g\.page|maps\.app\.goo\.gl|maps\.google\.[a-z.]+)$/, 'google'],
    [/(^|\.)(youtube\.com|youtu\.be)$/, 'youtube'],
    [/(^|\.)linkedin\.com$/, 'linkedin'],
    [/(^|\.)(x\.com|twitter\.com)$/, 'x'],
    [/(^|\.)pinterest\.[a-z.]+$/, 'pinterest'],
    [/(^|\.)(wa\.me|whatsapp\.com)$/, 'whatsapp'],
];

/** What a pasted text is, so nobody has to pick a kind first. */
export function kindOf(text) {
    const value = text.trim();
    if (/^[^\s@/]+@[^\s@/]+\.[a-z]{2,}$/i.test(value)) return 'email';
    if (/^\+?[\d\s()-]{8,}$/.test(value)) return 'whatsapp';
    try {
        const url = new URL(/^https?:/i.test(value) ? value : `https://${value}`);
        if (!url.hostname.includes('.')) return null;

        return hosts.find(([pattern]) => pattern.test(url.hostname))?.[1] ?? 'website';
    } catch {
        return null;
    }
}
