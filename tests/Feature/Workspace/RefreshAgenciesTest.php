<?php

namespace Tests\Feature\Workspace;

use App\Models\Automation;
use App\Models\Integration;
use Tests\TestCase;

/** An update can bring new automations and connections. Agencies that are already here get them too. */
class RefreshAgenciesTest extends TestCase
{
    public function test_new_things_come_in_and_own_choices_stay(): void
    {
        $this->agency();
        $before = Automation::query()->count();
        Automation::query()->where('key', 'raise_winner')->delete();
        Integration::query()->where('provider', 'google_ads')->delete();
        // As it was before the update: switched off, with an own number and without the newer ones.
        Automation::query()->where('key', 'pause_costly')->update(['enabled' => false, 'config' => ['cost_per_lead' => 555], 'when_text' => 'An old sentence', 'sort' => 99]);
        Automation::query()->create(['area' => 'crm', 'group' => 'Your own', 'key' => 'own-abc', 'when_text' => 'x', 'then_text' => 'y', 'is_own' => true, 'sort' => 1000]);
        Integration::for('website_form')->update(['status' => 'disconnected']);

        $this->artisan('agencies:refresh')->assertSuccessful();
        $this->artisan('agencies:refresh')->assertSuccessful();

        $this->enter(agency());
        $this->assertSame($before + 1, Automation::query()->count());
        $costly = Automation::query()->where('key', 'pause_costly')->sole();
        $this->assertFalse($costly->enabled);
        $this->assertEquals(['cost_per_lead' => 555, 'days' => 7, 'min_leads' => 3], $costly->config);
        $this->assertNotSame('An old sentence', $costly->when_text);
        $this->assertSame(['disconnected', 'disconnected'], [Integration::for('google_ads')->status, Integration::for('website_form')->status]);
    }
}
