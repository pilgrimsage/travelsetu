<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TrialVerificationLinkTest extends TestCase
{
    public function test_only_the_configured_dummy_trial_owner_gets_a_working_link(): void
    {
        $this->agency(status: 'trial');
        $owner = $this->owner();
        $owner->forceFill(['email' => 'owner@trial.example', 'email_verified_at' => null])->save();
        config(['mail.default' => 'log', 'travelsetu.verify_email' => true]);
        $this->actingAs($owner);

        foreach ([null, 'other@trial.example'] as $address) {
            config(['travelsetu.test_owner_email' => $address]);
            $this->get(route('verification.notice'))->assertInertia(fn (Assert $page) => $page->where('testLink', null));
        }

        config(['travelsetu.test_owner_email' => $owner->email]);
        $response = $this->get(route('verification.notice'))->assertOk();
        $url = $response->viewData('page')['props']['testLink'];
        $this->assertIsString($url);
        $this->get($url)->assertRedirect();
        $this->assertNotNull($owner->fresh()->email_verified_at);
    }
}
