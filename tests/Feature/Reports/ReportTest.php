<?php

namespace Tests\Feature\Reports;

use App\Models\Lead;
use App\Models\SavedReport;
use App\Services\Leads\LeadDesk;
use App\Services\Payments\Cashier;
use App\Services\Reports\LeadPool;
use App\Services\Reports\ReportBuilder;
use App\Support\DateRange;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Numbers that match the leads behind them. */
class ReportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency('scale');
        $this->practise('whatsapp', 'razorpay');
    }

    private function threeLeads(): Lead
    {
        $this->travelTo('2027-02-01 06:00:00');
        $this->lead(['name' => 'Asha Sen', 'destination' => 'Bali']);
        $lost = $this->lead(['name' => 'Karan Roy', 'destination' => 'Bhutan']);
        app(LeadDesk::class)->markLost($lost, 'Too expensive');
        $trip = $this->bookedTrip(['name' => 'Bina Thomas']);
        app(Cashier::class)->record($trip->invoices()->firstOrFail(), $trip->invoices()->firstOrFail()->amount, 'upi', []);
        $this->travelTo('2027-02-10 06:00:00');

        return $trip->lead;
    }

    public function test_each_number_opens_the_leads_behind_it(): void
    {
        $this->threeLeads();
        $this->actingAs($this->owner());
        $range = DateRange::of('last_90');
        $reports = app(ReportBuilder::class);
        $numbers = $reports->metrics($range, []);
        $this->assertSame([3, 1], [$numbers['leads']['value'], $numbers['sales']['value']]);

        foreach ($reports->funnel($range, []) as $step) {
            $this->get(route('reports.leads', ['stage' => $step['key'], 'range' => 'last_90']))->assertOk()->assertInertia(fn ($page) => $page->where('rows.page.total', $step['count']));
        }
        foreach ($reports->risks($range, []) as $risk) {
            $this->get(route('reports.leads', ['risk' => $risk['key'], 'range' => 'last_90']))->assertInertia(fn ($page) => $page->where('rows.page.total', $risk['count']));
        }
        $this->assertSame(3, array_sum(array_column($reports->priorities($range, []), 'count')), 'Every lead is in one group.');
        $this->assertSame(['Too expensive'], array_column($reports->lostReasons($range, []), 'reason'));
    }

    public function test_strange_filters_are_ignored(): void
    {
        $this->threeLeads();
        $this->actingAs($this->owner())->get(route('reports.leads', ['stage' => 'nothing', 'team' => '1 or 1=1', 'risk' => ['a'], 'range' => 'last_90']))->assertOk()->assertInertia(fn ($page) => $page->where('filters', [])->where('rows.page.total', 3));
        $this->assertSame([], array_diff(array_keys(LeadPool::FUNNEL), array_column(app(ReportBuilder::class)->funnel(DateRange::of('last_90'), []), 'key')));
    }

    public function test_the_period_before_gives_the_change(): void
    {
        $this->travelTo('2027-01-20 06:00:00');
        $this->lead();
        $this->travelTo('2027-02-05 06:00:00');
        $this->lead();
        $this->lead();
        $this->lead();
        $this->travelTo('2027-02-10 06:00:00');
        $this->assertSame(['value' => 3, 'change' => 200], app(ReportBuilder::class)->metrics(DateRange::of('month'), [])['leads']);
    }

    public function test_the_list_can_be_downloaded_by_checkers_and_is_safe_to_open(): void
    {
        $this->lead(['name' => '=HYPERLINK("http://bad.example")']);
        $this->actingAs($this->personWith('reports', 2))->get(route('reports.export', ['kind' => 'leads', 'range' => 'last_90']))->assertForbidden();
        $file = $this->actingAs($this->personWith('reports', 3))->get(route('reports.export', ['kind' => 'leads', 'range' => 'last_90']))->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'sheet');
        file_put_contents($path, $file->getContent());
        $sheet = IOFactory::load($path)->getActiveSheet();
        unlink($path);
        $cell = collect($sheet->toArray())->flatten()->first(fn ($value) => str_contains((string) $value, 'HYPERLINK'));
        $this->assertNotNull($cell);
        $this->assertStringStartsNotWith('=', $cell);
    }

    public function test_a_saved_report_belongs_to_its_maker(): void
    {
        $this->threeLeads();
        $maker = $this->personWith('reports', 2);
        $this->actingAs($maker)->post(route('reports.saved.store'), ['name' => 'Bhutan', 'metrics' => ['sales', 'leads', 'hacked'], 'columns' => ['name']])->assertSessionHasErrors('metrics.2');
        $this->post(route('reports.saved.store'), ['name' => 'Bhutan', 'metrics' => ['sales', 'leads'], 'columns' => ['name', 'destination'], 'filters' => ['destination' => 'Bhutan', 'range' => 'last_90']])->assertSessionHasNoErrors();
        $report = SavedReport::query()->sole();
        $this->assertSame(['leads', 'sales'], $report->config['metrics']);
        $this->get(route('reports', ['tab' => 'custom']))->assertInertia(fn ($page) => $page->where('saved.0.count', 2));

        $this->actingAs($this->personWith('reports', 2))->delete(route('reports.saved.destroy', $report))->assertForbidden();
        $this->onPlan('growth');
        $this->actingAs($maker)->post(route('reports.saved.store'), ['name' => 'x', 'metrics' => ['leads'], 'columns' => ['name']])->assertForbidden();
    }

    public function test_profit_is_for_people_who_approve_payments(): void
    {
        $this->threeLeads();
        $this->actingAs($this->personWith('reports', 3))->get(route('reports', ['tab' => 'profit']))->assertInertia(fn ($page) => $page->where('profit', null));
        $this->get(route('reports.export', 'profit'))->assertForbidden();
        $this->actingAs($this->member(rights: ['reports' => 3, 'payments' => 3]))->get(route('reports', ['tab' => 'profit']))->assertInertia(fn ($page) => $page->has('profit.trips'));
        $this->get(route('reports.export', 'profit'))->assertOk();
    }
}
