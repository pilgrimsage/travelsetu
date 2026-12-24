<?php

namespace Tests\Feature\Payments;

use App\Models\Customer;
use App\Services\Payments\Bookings;
use App\Services\Payments\Tax;
use Tests\TestCase;

class TaxTest extends TestCase
{
    private Tax $tax;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->tax = app(Tax::class);
    }

    private function settings(array $tax): void
    {
        agency()->putSettings(['tax' => $tax]);
    }

    public function test_tax_is_added_when_prices_are_kept_without_it(): void
    {
        $this->settings(['enabled' => true, 'gst_percent' => 5, 'prices_include_tax' => false]);
        $this->assertSame(88200.0, $this->tax->payable(84000));

        $this->settings(['prices_include_tax' => true]);
        $this->assertSame(84000.0, $this->tax->payable(84000));

        $lead = $this->lead();
        $lead->update(['quoted_amount' => 84000]);
        $this->settings(['prices_include_tax' => false]);
        $this->assertSame(88200.0, app(Bookings::class)->proposal($lead)['total']);
    }

    public function test_the_parts_always_add_up_to_what_was_paid(): void
    {
        $this->settings(['enabled' => true, 'gst_percent' => 5]);
        foreach ([84000, 25200.55, 1, 99999.99, 33333.33] as $amount) {
            $split = $this->tax->split($amount);
            $this->assertEqualsWithDelta($amount, $split['taxable'] + $split['tax'], 0.001);
            $this->assertEqualsWithDelta($split['tax'], array_sum(array_column($split['lines'], 'amount')), 0.001);
        }
    }

    public function test_a_customer_from_another_state_pays_igst(): void
    {
        $this->settings(['enabled' => true, 'gst_percent' => 5]);
        $home = new Customer(['name' => 'A', 'state' => 'west bengal']);
        $away = new Customer(['name' => 'B', 'state' => 'Maharashtra']);

        $this->assertSame(['CGST', 'SGST'], array_column($this->tax->split(105, $home)['lines'], 'label'));
        $this->assertSame([['label' => 'IGST', 'percent' => 5.0, 'amount' => 5.0]], $this->tax->split(105, $away)['lines']);
        $this->assertSame('Maharashtra', $this->tax->split(105, $away)['place_of_supply']);
    }

    public function test_no_tax_when_it_is_switched_off(): void
    {
        $this->settings(['enabled' => false]);
        $this->assertSame([], $this->tax->split(105)['lines']);
        $this->assertSame(105.0, $this->tax->payable(105));
    }
}
