<?php

namespace App\Enums;

/**
 * Every area of the app a role can be given rights to.
 */
enum Page: string
{
    case Marketing = 'marketing';
    case Leads = 'leads';
    case Inbox = 'inbox';
    case Pipeline = 'pipeline';
    case Calendar = 'calendar';
    case Itineraries = 'itineraries';
    case Bookings = 'bookings';
    case Documents = 'documents';
    case Payments = 'payments';
    case Customers = 'customers';
    case AfterSales = 'aftersales';
    case Feedback = 'feedback';
    case Funnel = 'funnel';
    case Calls = 'calls';
    case Spend = 'spend';
    case Reports = 'reports';
    case TeamSpace = 'teamspace';
    case Dashboard = 'dashboard';
    case Settings = 'settings';

    public function label(): string
    {
        return match ($this) {
            self::Marketing => 'Marketing',
            self::Leads => 'Leads',
            self::Inbox => 'All Inbox',
            self::Pipeline => 'Pipeline',
            self::Calendar => 'Calendar',
            self::Itineraries => 'Itineraries',
            self::Bookings => 'Bookings',
            self::Documents => 'Documents',
            self::Payments => 'Payments',
            self::Customers => 'Customers',
            self::AfterSales => 'After-sales',
            self::Feedback => 'Feedback',
            self::Funnel => 'Sales Funnel',
            self::Calls => 'AI Call Assist',
            self::Spend => 'AI & Spend',
            self::Reports => 'Reports',
            self::TeamSpace => 'Team Space',
            self::Dashboard => 'Dashboard',
            self::Settings => 'Settings',
        };
    }

    /** @return array<int, array{key: string, label: string}> */
    public static function options(): array
    {
        return array_map(fn (self $page) => ['key' => $page->value, 'label' => $page->label()], self::cases());
    }
}
