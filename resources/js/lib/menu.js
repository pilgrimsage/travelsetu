/** The side menu. "count" names a number the server shares with every page. */
export const groups = [
    {
        title: 'Find travellers',
        items: [
            { page: 'marketing', label: 'Marketing', icon: 'speakerphone', route: 'marketing.index', match: 'marketing.*' },
            { page: 'leads', label: 'Leads', icon: 'user-plus', route: 'leads.index', match: 'leads.*', count: 'leads' },
            { page: 'inbox', label: 'All Inbox', icon: 'inbox', route: 'inbox', match: 'inbox*', count: 'inbox', loud: true },
        ],
    },
    {
        title: 'Win the booking',
        items: [
            { page: 'pipeline', label: 'Pipeline', icon: 'layout-kanban', route: 'pipeline', match: 'pipeline*' },
            { page: 'calendar', label: 'Calendar', icon: 'calendar-event', route: 'calendar', match: 'calendar*' },
            { page: 'itineraries', label: 'Itineraries', icon: 'route', route: 'itineraries.index', match: 'itineraries.*' },
        ],
    },
    {
        title: 'Deliver the trip',
        items: [
            { page: 'bookings', label: 'Bookings', icon: 'briefcase', route: 'bookings.index', match: 'bookings.*' },
            { page: 'documents', label: 'Documents', icon: 'file-text', route: 'documents.index', match: 'documents.*' },
            { page: 'payments', label: 'Payments', icon: 'receipt', route: 'payments.index', match: 'payments.*' },
        ],
    },
    {
        title: 'Keep them coming back',
        items: [
            { page: 'customers', label: 'Customers', icon: 'users', route: 'customers.index', match: 'customers.*' },
            { page: 'aftersales', label: 'After-sales', icon: 'heart', route: 'aftersales.index', match: 'aftersales.*' },
            { page: 'feedback', label: 'Feedback', icon: 'star', route: 'feedback', match: 'feedback*' },
        ],
    },
    {
        title: 'Sales funnel',
        items: [
            { page: 'funnel', label: 'Sales Funnel', icon: 'filter', route: 'funnel', match: 'funnel*' },
            { page: 'calls', label: 'AI Call Assist', icon: 'phone-call', route: 'calls.index', match: 'calls.*' },
            { page: 'spend', label: 'AI & Spend', icon: 'coin', route: 'spend', match: 'spend' },
        ],
    },
    {
        title: 'Run the agency',
        items: [
            { page: 'dashboard', label: 'Dashboard', icon: 'layout-dashboard', route: 'dashboard', match: 'dashboard' },
            { page: 'reports', label: 'Reports', icon: 'chart-bar', route: 'reports', match: 'reports*' },
            { page: 'teamspace', label: 'Team Space', icon: 'messages', route: 'team-space', match: 'team-space*', count: 'team' },
            { page: 'settings', label: 'Settings', icon: 'settings', route: 'settings.show', match: 'settings.*' },
        ],
    },
];

export const allItems = groups.flatMap((group) => group.items);
