<?php

namespace Database\Seeders\Demo;

use App\Models\Automation;
use App\Models\BankAccount;
use App\Models\BusinessDocument;
use App\Models\Campaign;
use App\Models\CampaignStat;
use App\Models\Integration;
use App\Models\ItineraryTemplate;
use App\Models\MessageTemplate;
use App\Models\PlatformCampaign;
use App\Models\PriceItem;
use App\Models\Role;
use App\Models\ShareEvent;
use App\Models\User;
use App\Services\Ads\AdPlatforms;
use Illuminate\Support\Facades\DB;

/**
 * The agency itself: details, team, connections, price list and campaigns.
 */
class BusinessPart
{
    public function run(DemoData $data, User $owner): void
    {
        $this->details();
        $this->team($data, $owner);
        $this->connections($owner);
        $this->prices($data, $owner);
        $this->itineraries($owner);
        $this->campaigns($data, $owner);
        $this->templates($owner);
    }

    private function details(): void
    {
        agency()->update([
            'tagline' => 'Bhutan specialists since 2014', 'website' => 'https://dasuholidays.example', 'support_email' => 'hello@dasuholidays.example',
            'support_phone' => '+91 55500 20001', 'address_line' => '2nd Floor, 14 Park Street', 'postal_code' => '700016', 'business_type' => 'Private Limited',
            'gstin' => '19AABCD1234E1ZP', 'pan' => 'AABCD1234E', 'udyam' => 'UDYAM-WB-10-0044321', 'iato' => 'IATO/AM/2019/4412',
            'card' => ['links' => [
                ['key' => 'website', 'url' => 'https://dasuholidays.example', 'on' => true],
                ['key' => 'whatsapp', 'url' => '+91 55500 20001', 'on' => true],
                ['key' => 'instagram', 'url' => 'https://instagram.com/dasuholidays.example', 'on' => true],
                ['key' => 'facebook', 'url' => 'https://facebook.com/dasuholidays.example', 'on' => true],
            ]],
        ]);
        agency()->putSettings([
            'booking' => ['opens_at' => '10:00', 'closes_at' => '19:00'],
            'tax' => ['enabled' => true, 'gst_percent' => 5, 'prices_include_tax' => true],
            'review_link' => 'https://reviews.example/dasu-holidays',
            'aftersales' => ['friend_gift' => 'an added night'],
        ]);

        BankAccount::query()->create([
            'label' => 'Main current account', 'bank_name' => 'HDFC Bank', 'account_name' => 'DASU Holidays Pvt Ltd', 'account_number' => '50100234567890',
            'ifsc' => 'HDFC0000123', 'branch' => 'Park Street, Kolkata', 'is_primary' => true,
        ]);

        foreach ([['GST certificate', 'gst', true], ['Udyam certificate', 'registration', true], ['PAN card', 'pan', false]] as [$name, $type, $isShared]) {
            BusinessDocument::query()->create(['name' => $name, 'type' => $type, 'is_shared' => $isShared, ...SampleFile::save('business', $name, 'DASU Holidays Pvt Ltd')]);
        }

        foreach (['sent' => 34, 'view' => 27, 'save' => 11] as $kind => $times) {
            for ($i = 0; $i < $times; $i++) {
                ShareEvent::query()->create(['subject' => 'card', 'kind' => $kind, 'created_at' => now()->subMinutes(120 + $i * 911)]);
            }
        }
    }

    private function team(DemoData $data, User $owner): void
    {
        $owner->forceFill(['email_verified_at' => now(), 'speciality' => 'Bhutan, Bali', 'language' => 'English', 'last_seen_at' => now()])->save();
        $data->team['maya'] = $owner;

        foreach ([
            ['arjun', 'Arjun Lal', 'team_leader', 'Europe, honeymoons', '+91 55500 20002'],
            ['sara', 'Sara Iqbal', 'sales_agent', 'Middle East, luxury', '+91 55500 20003'],
        ] as [$key, $name, $role, $speciality, $phone]) {
            $user = new User([
                'name' => $name, 'email' => "{$key}@dasuholidays.example", 'password' => 'password', 'phone' => $phone,
                'role_id' => Role::query()->where('key', $role)->value('id'), 'speciality' => $speciality, 'language' => 'English',
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $data->team[$key] = $user;
        }
    }

    /** Sandbox means: everything works on screen, nothing leaves the server. */
    private function connections(User $owner): void
    {
        Integration::query()->whereIn('provider', ['whatsapp', 'facebook', 'instagram', 'email', 'razorpay', 'meta_ads', 'google_ads'])
            ->update(['status' => 'sandbox', 'checked_at' => now(), 'connected_by' => $owner->id]);
        Integration::query()->whereIn('provider', ['meta_ads', 'google_ads'])->each(fn (Integration $account) => $account->remember('synced_at', now()->toIso8601String()));
        // The enquiry form is our own page, so it is always real.
        Integration::for('website_form')->update(['status' => 'connected', 'credentials' => ['site' => 'https://dasuholidays.example'], 'config' => ['site' => 'https://dasuholidays.example'], 'checked_at' => now(), 'connected_by' => $owner->id]);
        agency()->putSettings(['email' => ['signature' => "Maya Kapoor\nDASU Holidays, Bhutan specialists"]]);
    }

    private function prices(DemoData $data, User $owner): void
    {
        $spring = [$data->date(-30), $data->date(330)];
        foreach ([
            ['Bhutan 3N/4D deluxe', 'package', 'Bhutan', 3, '3 Star Premium', 38000, 30500, 'person'],
            ['Bhutan 4N/5D standard', 'package', 'Bhutan', 4, '3 Star', 42500, 34200, 'person'],
            ['Bhutan 5N/6D standard', 'package', 'Bhutan', 5, '3 Star', 48000, 38900, 'person'],
            ['Bhutan 5N/6D deluxe', 'package', 'Bhutan', 5, '3 Star Premium', 55000, 44000, 'person'],
            ['Bhutan 6N/7D standard', 'package', 'Bhutan', 6, '3 Star', 57500, 46800, 'person'],
            ['Manali 3N/4D', 'package', 'Manali', 3, '3 Star', 12999, 9800, 'person'],
            ['Bali 6N/7D', 'package', 'Bali', 6, '4 Star', 86000, 70500, 'person'],
            ['Kerala 4N/5D', 'package', 'Kerala', 4, '4 Star', 36500, 29000, 'person'],
            ['Santorini 7N/8D', 'package', 'Santorini', 7, '4 Star', 255000, 214000, 'person'],
            ['Dubai and Maldives 9N/10D', 'package', 'Dubai + Maldives', 9, '5 Star', 410000, 339000, 'person'],
            ['Bagdogra private transfer', 'transfer', 'Bhutan', null, null, 6500, 5200, 'vehicle'],
            ['Oia cave suite', 'hotel', 'Santorini', null, '5 Star', 24000, 19500, 'night'],
        ] as [$name, $category, $destination, $nights, $hotel, $price, $cost, $unit]) {
            PriceItem::query()->create([
                'name' => $name, 'category' => $category, 'destination' => $destination, 'nights' => $nights, 'hotel_category' => $hotel, 'price' => $price,
                'supplier_cost' => $cost, 'unit' => $unit, 'season' => 'All year', 'valid_from' => $spring[0], 'valid_to' => $spring[1],
                'status' => 'approved', 'approved_by' => $owner->id, 'approved_at' => now()->subDays(20),
            ]);
        }
        PriceItem::query()->create(['name' => 'Bumthang extension 2N', 'category' => 'package', 'destination' => 'Bhutan', 'nights' => 2, 'hotel_category' => '3 Star', 'price' => 19500, 'supplier_cost' => 16000, 'season' => 'Festival weeks', 'status' => 'draft']);
    }

    private function itineraries(User $owner): void
    {
        $rows = json_decode(file_get_contents(database_path('data/demo/itineraries.json')), true, flags: JSON_THROW_ON_ERROR);
        // The three starters every new agency gets are part of this richer set.
        ItineraryTemplate::query()->forceDelete();
        foreach ($rows as $row) {
            ItineraryTemplate::query()->create($row + ['created_by' => $owner->id]);
        }
    }

    private function campaigns(DemoData $data, User $owner): void
    {
        $setup = [
            'Bhutan, Kolkata 25 to 45' => [100, ['Kolkata', 'Siliguri'], '25-45', ['Trekking', 'Mountains', 'Buddhism'], [
                'headline' => 'Bhutan in 6 days, from ₹48,000', 'text' => 'Permits, hotels and a private car, all arranged.', 'tap' => 'form', 'ask' => ['travel_date', 'people'], 'destination' => 'Bhutan',
                'photo' => SampleFile::scene(['#2E6F8E', '#F6C9A0', '#FFF1D6', '#5E8FA0', '#2F6E68', '#0B3B2F'], 0.4),
            ]],
            'Manali snow package, search' => [46, ['Delhi', 'Chandigarh', 'Kolkata'], '22-50', [], [
                'headlines' => ['Manali snow package', 'From ₹12,999 for 3 nights', 'Solang Valley and a cab', 'Hotels with a mountain view'], 'texts' => ['Three nights in Manali with a private cab and breakfast. Ask for your dates.', 'Snow in Solang Valley, planned by people who know the roads.'],
                'keywords' => ['manali tour package', 'manali snow package', 'solang valley trip', 'manali 3 nights 4 days'], 'tap' => 'form', 'ask' => ['travel_date', 'people'], 'destination' => 'Manali',
            ]],
            'Honeymoon reels, retargeting' => [125, ['Mumbai', 'Pune', 'Kolkata'], '24-38', ['Weddings', 'Honeymoon'], [
                'headline' => 'Your first trip together', 'text' => 'Bali, Maldives and Santorini planned around your wedding.', 'tap' => 'whatsapp', 'first_message' => 'Hi, I saw your ad. Can you share the price?',
                'photo' => SampleFile::scene(['#6A4C7D', '#FFB38A', '#FFE9C9', '#A5688A', '#6B3F63', '#33213C'], 1.7),
            ]],
            'Kerala low season' => [130, ['Bengaluru', 'Chennai'], '28-60', ['Family travel'], ['headline' => 'Kerala is quiet now', 'text' => 'Munnar and a houseboat, 20% lower rates.']],
            'Newsletter offer' => [40, [], '18-65', [], ['headline' => 'Early bird for past travellers', 'text' => 'Book the spring dates before anyone else.']],
        ];

        foreach ($data->rows['campaigns'] as $row) {
            [$days, $places, $age, $interests, $creative] = $setup[$row['name']];
            $ends = $row['status'] === 'active' ? null : $data->date(-12);
            $campaign = Campaign::query()->create([
                'name' => $row['name'], 'platform' => $row['platform'], 'type' => $row['type'], 'status' => $row['status'], 'created_by' => $owner->id,
                'audience' => ['locations' => $places, 'age' => $age, 'gender' => 'all', 'languages' => ['English', 'Hindi'], 'interests' => $interests],
                'channels' => [$row['platform']], 'creative' => $creative + ['cta' => 'Get a quote'],
                'starts_on' => $data->date(-$days), 'ends_on' => $ends, 'budget_daily' => $row['spend'] ? round($row['spend'] / $days, -1) : null,
            ]);
            $this->stats($campaign, $data, $days, $ends ? 12 : 0, $row['spend'], $this->copy($campaign));
        }
        // Long trips are worth a dear lead, so this agency has a higher limit than most.
        Automation::query()->where('key', 'pause_costly')->update(['config->cost_per_lead' => 4000]);
    }

    /** The campaign in the practice ad account, when it runs on a platform that TravelSetu can steer. */
    private function copy(Campaign $campaign): ?PlatformCampaign
    {
        $provider = AdPlatforms::CONNECTIONS[$campaign->platform] ?? null;
        if (! in_array($provider, ['meta_ads', 'google_ads'], true)) {
            return null;
        }
        $copy = $campaign->platforms()->create([
            'provider' => $provider, 'account_id' => AdPlatforms::idOf(Integration::for($provider)), 'status' => 'active', 'is_practice' => true, 'budget_daily' => $campaign->budget_daily,
            'parts' => ['ours' => true, 'on_at' => $campaign->starts_on->toIso8601String()], 'seen_at' => now(),
        ]);
        $copy->update(['external_id' => "practice-{$copy->id}"]);

        return $copy;
    }

    /** Spread the spend over the days, a little uneven, adding up to the total. */
    private function stats(Campaign $campaign, DemoData $data, int $days, int $endedDaysAgo, float $spend, ?PlatformCampaign $copy): void
    {
        $weights = [];
        for ($day = $days; $day >= $endedDaysAgo; $day--) {
            $weights[$day] = 80 + mt_rand(0, 40);
        }
        $rows = [];
        $left = $spend;
        foreach ($weights as $day => $weight) {
            $amount = $day === $endedDaysAgo ? round($left, 2) : round($spend * $weight / array_sum($weights));
            $left -= $amount;
            $rows[] = [
                'agency_id' => agency()->id, 'campaign_id' => $campaign->id, 'platform_campaign_id' => $copy?->id, 'date' => $data->date(-$day)->toDateString(), 'spend' => $amount,
                'impressions' => (int) ($amount * mt_rand(9, 13)), 'clicks' => (int) ($amount * mt_rand(20, 30) / 100), 'source' => 'sandbox',
                'created_at' => now(), 'updated_at' => now(),
            ];
        }
        $spend > 0 && CampaignStat::query()->insert($rows);
    }

    private function templates(User $owner): void
    {
        foreach ([
            ['trip_news', 'utility', 'approved', 'Hi {name}, there is an update about {dest}. Reply here and we will help you right away.'],
            ['welcome_home', 'marketing', 'approved', 'Welcome home, {name}! It was lovely planning {dest} for you. How was it?'],
            ['festival_offer', 'marketing', 'waiting', '{name}, the Paro festival dates are open. Shall I hold a room for you?'],
        ] as [$name, $category, $approval, $body]) {
            MessageTemplate::query()->create(['name' => $name, 'category' => $category, 'approval' => $approval, 'body' => $body, 'created_by' => $owner->id]);
        }
        DB::table('aftersales_rules')->where('agency_id', agency()->id)->where('key', 'welcome_home')
            ->update(['template_id' => MessageTemplate::query()->where('name', 'welcome_home')->value('id')]);
    }
}
