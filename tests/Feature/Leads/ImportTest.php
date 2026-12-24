<?php

namespace Tests\Feature\Leads;

use App\Models\Lead;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImportTest extends TestCase
{
    private const CSV = "Customer Name,Mobile,Destination,Date of travel,Pax,Budget\nAsha Pillai,+91 55500 61001,Kerala,20/04/2027,2,30000\nRahul Sen,+91 55500 61002,Bhutan,2027-05-01,4,\nAsha P,55500 61001,Goa,,,\n,+91 55500 61003,Goa,,,\n";

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->actingAs($this->owner());
    }

    public function test_a_file_is_checked_first_and_saved_only_on_yes(): void
    {
        $response = $this->postJson(route('leads.import.preview'), ['file' => UploadedFile::fake()->createWithContent('leads.csv', self::CSV)])->assertOk();

        $this->assertSame(0, Lead::query()->count());
        $rows = $response->json('rows');
        $this->assertCount(4, $rows);
        $this->assertSame(['Asha Pillai', 'Kerala', '2027-04-20', 2], [$rows[0]['data']['name'], $rows[0]['data']['destination'], $rows[0]['data']['travel_date'], (int) $rows[0]['data']['adults']]);
        $this->assertNotNull($rows[2]['duplicate']);
        $this->assertNotEmpty($rows[3]['problems']);
    }

    public function test_a_date_in_the_indian_order_is_read_day_first(): void
    {
        $csv = "name,phone,travel date\nAsha,+91 55500 61001,03/04/2027\n";
        $rows = $this->postJson(route('leads.import.preview'), ['file' => UploadedFile::fake()->createWithContent('leads.csv', $csv)])->json('rows');

        $this->assertSame('2027-04-03', $rows[0]['data']['travel_date']);
    }

    public function test_a_broken_file_gets_a_clear_answer(): void
    {
        $this->postJson(route('leads.import.preview'), ['file' => UploadedFile::fake()->create('leads.exe', 10)])->assertUnprocessable();
    }
}
