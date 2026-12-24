/** How each outside account looks, and where people find its keys. */
export const providers = {
    whatsapp: {
        icon: 'brand-whatsapp',
        tone: 'green',
        text: 'Read and answer WhatsApp messages from the inbox.',
        docs: 'https://developers.facebook.com/documentation/business-messaging/whatsapp/get-started',
        steps: [
            'In Meta for Developers, open your app with the WhatsApp use case, then API Setup. No app yet? The official guide below shows how to make one.',
            'Copy the phone number ID and the WhatsApp Business account ID. Meta also calls the second one Messaging account ID.',
            'In Meta Business Settings, open System users. Give a system user your app and your WhatsApp account, then generate a token. It needs whatsapp_business_messaging, whatsapp_business_management and business_management.',
            'The app secret is in your app, under App settings, Basic.',
        ],
        listen: 'In your Meta app, open WhatsApp, Configuration. Enter this address and this word, save, then subscribe to messages and message_template_status_update.',
    },
    facebook: {
        icon: 'brand-messenger',
        tone: 'blue',
        text: 'Read and answer Messenger chats from the inbox.',
        docs: 'https://developers.facebook.com/documentation/business-messaging/messenger-platform/get-started',
        steps: [
            'The page ID is on your Facebook page, under About, Page transparency.',
            'In Meta for Developers, open your app, then Messenger API Setup. Connect your page there and copy its token. It needs pages_messaging and pages_manage_metadata.',
            'The app secret is in your app, under App settings, Basic.',
        ],
        listen: 'In your Meta app, open Messenger API Setup, Configure webhooks. Enter this address and this word, save, then subscribe to messages and message_deliveries. The app has to be published.',
    },
    instagram: {
        icon: 'brand-instagram',
        tone: 'purple',
        text: 'Read and answer Instagram messages from the inbox.',
        docs: 'https://developers.facebook.com/documentation/business-messaging/instagram-messaging/get-started',
        steps: [
            'Your Instagram account must be a professional account connected to your Facebook page.',
            'In the Instagram app, open Settings, Messages and story replies, Message controls, Connected tools. Switch on Allow access to messages.',
            'In Meta for Developers, open your app, then Messenger, Instagram settings. Copy the account ID and the token of the linked page. It needs instagram_basic, instagram_manage_messages and pages_manage_metadata.',
            'The app secret is in your app, under App settings, Basic.',
        ],
        listen: 'In your Meta app, open Messenger, Instagram settings. Enter this address and this word under webhooks, save, then subscribe to messages. The app has to be published.',
    },
    email: {
        icon: 'mail',
        tone: 'gray',
        text: 'Send email from your own address, and see the answers in the inbox.',
        steps: [
            'Ask your mail provider for the SMTP host, port, username and password. Port 587 is the usual one.',
            'To see answers here too, also fill in the IMAP host, for example imap.gmail.com. TravelSetu looks every 5 minutes. Nothing in your mailbox is changed.',
            'Gmail and Google Workspace: switch on 2-Step Verification, make an app password, and use that one here.',
            'Microsoft 365: your administrator has to allow authenticated SMTP. Microsoft does not let other programs read mail with a password, so leave IMAP empty there.',
        ],
    },
    razorpay: {
        icon: 'credit-card',
        tone: 'blue',
        text: 'Payment links by UPI, card and netbanking. The money goes straight to your own account.',
        docs: 'https://razorpay.com/docs/payments/dashboard/account-settings/api-keys',
        steps: [
            'In Razorpay, open Account & Settings, Websites & API keys, and generate a key in Live mode.',
            'Choose a webhook secret yourself: any long word nobody can guess. You need it again in Razorpay after you connect.',
        ],
        listen: 'In Razorpay, open Account & Settings, Webhooks. Add this address with your webhook secret and the event payment_link.paid. Payments are marked paid by themselves after that.',
    },
    meta_ads: {
        icon: 'brand-meta',
        tone: 'blue',
        text: 'Post ads on Facebook and Instagram from here. Their cost and their leads come in by themselves.',
        docs: 'https://developers.facebook.com/documentation/ads-commerce/marketing-api/get-started/authorization',
        steps: [
            'The ad account ID is in Ads Manager, at the top left next to the name of the account.',
            'The page ID is on your Facebook page, under About, Page transparency.',
            'In Meta for Developers, open your app. The one you made for WhatsApp or Messenger is fine. Add the Marketing API to it.',
            'In Meta Business Settings, open System users. Give a system user your app, your ad account and your page, each with full control. Then generate a token with ads_management, ads_read, leads_retrieval, pages_manage_ads, pages_manage_metadata, pages_read_engagement and pages_show_list.',
            'The app secret is in your app, under App settings, Basic.',
            'Your ad account has to count in your home currency. It also needs a way to pay, or Meta shows no ad.',
        ],
        listen: 'In your Meta app, open Webhooks and choose Page. Enter this address and this word, save, then subscribe to leadgen. Is the address of Messenger there already? Leave it and only add leadgen.',
        off: 'The saved keys are deleted. Ads that run now go on and cost money until you pause them in Ads Manager.',
        practice: 'You are practising. An ad you start here shows up as if it ran, and nothing is posted or paid.',
    },
    google_ads: {
        icon: 'brand-google',
        tone: 'coral',
        text: 'Post ads in Google search from here. Their cost and their leads come in by themselves.',
        docs: 'https://developers.google.com/google-ads/api/docs/oauth/service-accounts',
        steps: [
            'The customer ID is at the top right in Google Ads: 10 digits.',
            'In Google Cloud, make a project. Switch on the Google Ads API and the Data Manager API for it.',
            'In the same project, open Google Ads API, Overview, and apply for Explorer access under Upgrade access level. Before that, Google only lets you use test accounts.',
            'Make a service account with the role Service Usage Consumer. Under Keys, add a key of the type JSON. That is the file you choose here.',
            'In Google Ads, open Admin, Access and security, Users. Add the email of the service account with standard access.',
            'In Google Ads, open Admin, Account settings, and switch on auto-tagging. Without it nobody can see which click became a booking.',
            'For the conversion action ID, open Goals, Conversions in Google Ads and click your conversion for bookings. It is the number next to Conversion type ID.',
        ],
        isOptional: true,
        listen: 'Lead forms that TravelSetu makes are linked already. Did you make one in Google Ads yourself? Give it this address and this key.',
        off: 'The saved key is deleted. Ads that run now go on and cost money until you pause them in Google Ads.',
        practice: 'You are practising. An ad you start here shows up as if it ran, and nothing is posted or paid.',
    },
    google_business: { icon: 'map-pin', tone: 'coral', text: 'Your listing on Google Maps' },
    website_form: { icon: 'world', tone: 'green', text: 'A page where travellers tell you what they want.' },
    tiktok: { icon: 'brand-tiktok', tone: 'gray', text: 'Short videos for younger travellers' },
    youtube: { icon: 'brand-youtube', tone: 'red', text: 'Video ads and trip films' },
    linkedin: { icon: 'brand-linkedin', tone: 'blue', text: 'Company trips and group travel' },
    x: { icon: 'brand-x', tone: 'gray', text: 'Short posts and offers' },
    snapchat: { icon: 'ghost', tone: 'amber', text: 'Offers for a young crowd' },
    pinterest: { icon: 'brand-pinterest', tone: 'red', text: 'Ideas for honeymoons and family trips' },
};

export const connectionStatus = {
    connected: { label: 'Connected', tone: 'green', icon: 'check' },
    sandbox: { label: 'Practice', tone: 'amber', icon: 'flag' },
    error: { label: 'Needs attention', tone: 'red', icon: 'alert-triangle' },
    disconnected: { label: 'Not connected', tone: 'gray', icon: 'link-off' },
};

export const levels = [
    { value: 0, label: 'No access', icon: 'lock', tone: 'gray', text: 'The page is hidden' },
    { value: 1, label: 'Viewer', icon: 'eye', tone: 'blue', text: 'Can look' },
    { value: 2, label: 'Maker', icon: 'pencil', tone: 'amber', text: 'Can add and change' },
    { value: 3, label: 'Checker', icon: 'shield-check', tone: 'green', text: 'Can approve, delete and download lists' },
];

/** "3 Checker, 9 Maker, 4 Viewer" */
export function rightsText(rights) {
    const all = Object.values(rights);
    if (all.every((level) => level === 3)) return 'Can do everything';
    const parts = [3, 2, 1].map((level) => [level, all.filter((l) => l === level).length]).filter(([, count]) => count);

    return parts.length ? parts.map(([level, count]) => `${count} ${levels[level].label}`).join(', ') : 'No access yet';
}

export const priceCategories = {
    package: 'Package',
    hotel: 'Hotel',
    transfer: 'Transfer',
    activity: 'Activity',
    flight: 'Flight',
    visa: 'Visa',
    other: 'Other',
};
export const priceUnits = { person: 'per person', night: 'per night', vehicle: 'per vehicle', group: 'for the group' };
