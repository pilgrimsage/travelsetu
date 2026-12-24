<?php

namespace Tests\Feature\Itineraries;

use App\Enums\Channel;
use App\Enums\LeadStatus;
use App\Exceptions\UserFacing;
use App\Models\ItineraryVersion;
use App\Models\PriceItem;
use App\Services\Itineraries\ItineraryBuilder;
use App\Services\Itineraries\ItineraryDocument;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** From a master plan to a price the traveller says yes to. */
class ItineraryTest extends TestCase
{
    private ItineraryBuilder $builder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp', 'email');
        $this->builder = app(ItineraryBuilder::class);
    }

    private function sent(?float $perPerson = 42000): ItineraryVersion
    {
        $version = $this->draftFor($this->lead(), $perPerson);
        $this->builder->send($version, Channel::WhatsApp, null, $this->owner());

        return $version->fresh(['itinerary.lead']);
    }

    public function test_a_lead_gets_the_plan_and_the_price_for_the_same_place_and_length(): void
    {
        foreach ([4 => 36000, 5 => 42000] as $nights => $price) {
            PriceItem::query()->create(['name' => "Bhutan {$nights}N", 'category' => 'package', 'destination' => 'Bhutan', 'nights' => $nights, 'hotel_category' => '3 Star', 'price' => $price, 'supplier_cost' => $price - 8000, 'unit' => 'person', 'status' => 'approved']);
        }
        $lead = $this->lead(['nights' => 5, 'adults' => 2, 'children' => 1]);
        $template = $this->builder->templateFor($lead);
        $version = $this->builder->start($template, $lead, $this->owner())->fresh();

        $this->assertSame(['Bhutan', 5], [$template->destination, $template->nights]);
        $this->assertSame(['Priya Nair', '2027-04-20'], [$version->content['trip']['name'], $version->content['trip']['travel_date']]);
        $this->assertSame([42000.0, 34000.0, 126000.0], [$version->base_price, $version->supplier_cost, $version->total]);
    }

    public function test_a_price_that_nobody_approved_is_never_used(): void
    {
        PriceItem::query()->create(['name' => 'Bhutan 5N', 'category' => 'package', 'destination' => 'Bhutan', 'nights' => 5, 'hotel_category' => '3 Star', 'price' => 42000, 'unit' => 'person', 'status' => 'pending']);
        $lead = $this->lead();
        $version = $this->builder->start($this->builder->templateFor($lead), $lead);

        $this->assertNull($version->base_price);
        $this->expectExceptionMessage('There is no price for 5 nights');
        $this->builder->send($version, Channel::WhatsApp, null, $this->owner());
    }

    public function test_discounts_are_worked_out_per_person(): void
    {
        $version = $this->draftFor($this->lead(['adults' => 3]), 41999);
        $this->assertSame([41999.0, 125997.0], [$version->price_per_person, $version->total]);

        $version = $this->builder->save($version, ['discount_type' => 'percent', 'discount_value' => 10]);
        $this->assertSame([37799.0, 113397.0], [$version->price_per_person, $version->total]);

        $version = $this->builder->save($version, ['discount_type' => 'amount', 'discount_value' => 50000]);
        $this->assertSame(0.0, (float) $version->price_per_person);
    }

    public function test_sending_moves_the_lead_and_keeps_the_quote(): void
    {
        $version = $this->sent();
        $lead = $version->itinerary->lead;

        $this->assertSame(['sent', '2027-02-17'], [$version->status, $version->valid_until->toDateString()]);
        $this->assertSame([LeadStatus::ItinerarySent, 84000.0], [$lead->status, $lead->quoted_amount]);
        $this->assertStringContainsString(route('public.itinerary', $version->token), $lead->conversations()->first()->messages()->latest('id')->first()->body);
    }

    public function test_what_the_traveller_received_never_changes(): void
    {
        $first = $this->sent();
        $this->actingAs($this->owner())->patch(route('itineraries.update', $first), ['content' => ['title' => 'A longer plan'] + $first->content, 'base_price' => 45000])->assertSessionHasNoErrors();

        $second = ItineraryVersion::query()->where('number', 2)->sole();
        $this->assertSame([42000.0, 'sent', 45000.0, 'draft'], [$first->fresh()->base_price, $first->fresh()->status, $second->base_price, $second->status]);
        $this->assertNotSame($first->token, $second->token);
        auth()->logout();
        $this->get(route('public.itinerary', $second->token))->assertNotFound();

        $this->builder->send($second->load('itinerary.lead'), Channel::WhatsApp, null, $this->owner());
        $this->assertSame('replaced', $first->fresh()->status);
        $this->get(route('public.itinerary', $first->token))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('plan.newer', route('public.itinerary', $second->token)));
        $this->post(route('public.itinerary.approve', $first->token), ['name' => 'Priya Nair', 'agree' => true])->assertSessionHasErrors('form');
    }

    public function test_the_traveller_approves_and_the_team_is_told(): void
    {
        $version = $this->sent();
        $this->post(route('public.itinerary.approve', $version->token), ['name' => 'Priya Nair'])->assertSessionHasErrors('agree');
        $this->post(route('public.itinerary.approve', $version->token), ['name' => 'Priya Nair', 'agree' => true])->assertSessionHasNoErrors();

        $version->refresh();
        $this->assertSame(['approved', 'Priya Nair'], [$version->status, $version->approved_by_name]);
        $lead = $version->itinerary->lead->fresh();
        $this->assertSame(LeadStatus::Negotiating, $lead->status);
        $this->assertTrue($lead->needs_human);
    }

    public function test_an_old_quote_cannot_be_approved(): void
    {
        $version = $this->sent();
        $this->travel(9)->days();
        $this->post(route('public.itinerary.approve', $version->token), ['name' => 'Priya Nair', 'agree' => true])->assertSessionHasErrors(['form' => 'This quote has expired. Ask us for a fresh price.']);
        $this->assertNull($version->fresh()->approved_at);
    }

    public function test_only_real_visits_are_counted(): void
    {
        $version = $this->sent();
        $this->get(route('public.itinerary', $version->token), ['User-Agent' => 'WhatsApp/2.23'])->assertOk();
        $this->actingAs($this->owner())->get(route('public.itinerary', $version->token))->assertOk();
        $this->assertSame(0, $version->fresh()->views);

        auth()->logout();
        $this->get(route('public.itinerary', $version->token), ['User-Agent' => 'Mozilla/5.0 (Linux; Android 16) Chrome/140 Mobile'])->assertOk();
        $this->assertSame(1, $version->fresh()->views);
    }

    public function test_the_traveller_never_sees_costs_or_empty_placeholders(): void
    {
        $version = $this->draftFor($this->lead());
        $this->builder->save($version, ['supplier_cost' => 33333, 'discount_type' => 'amount', 'discount_value' => 1111, 'discount_reason' => 'Friend of the owner']);
        $version->itinerary->lead->update(['travel_date' => null]);
        $content = $version->fresh()->content;
        $content['trip']['travel_date'] = null;
        $version->fresh()->update(['content' => $content]);
        $this->builder->send($version->fresh(['itinerary.lead']), Channel::WhatsApp, null, $this->owner());

        $page = $this->get(route('public.itinerary', $version->token))->assertOk()->getContent();
        foreach (['{{', '33333', 'supplier_cost', 'Friend of the owner'] as $hidden) {
            $this->assertStringNotContainsString($hidden, html_entity_decode($page));
        }
        $this->get(route('public.itinerary.pdf', $version->token))->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    public function test_a_plan_downloads_as_pdf_word_and_excel(): void
    {
        $version = $this->draftFor($this->lead());
        $this->actingAs($this->owner());
        foreach (['pdf' => '%PDF', 'word' => 'PK', 'excel' => 'PK'] as $format => $start) {
            $this->assertStringStartsWith($start, $this->get(route('itineraries.download', [$version, $format]))->assertOk()->getContent());
        }
        $document = app(ItineraryDocument::class)->fromVersion($version->load('itinerary'));
        $this->assertCount(count($version->content['days']), $document['days']);
    }

    public function test_only_a_checker_may_change_a_shared_master(): void
    {
        $version = $this->draftFor($this->lead());
        $master = $version->itinerary->template;
        $this->builder->save($version, ['content' => ['title' => 'Our new Bhutan plan'] + $version->content]);

        $this->actingAs($this->personWith('itineraries', 2))->post(route('itineraries.copy', $version), ['master' => true])->assertSessionHasErrors('form');
        $this->assertNotSame('Our new Bhutan plan', $master->fresh()->content['title']);

        $this->actingAs($this->personWith('itineraries', 3))->post(route('itineraries.copy', $version), ['master' => true])->assertSessionHasNoErrors();
        $this->assertSame('Our new Bhutan plan', $master->fresh()->content['title']);
        $this->assertArrayNotHasKey('trip', $master->fresh()->content);
    }

    public function test_the_plan_limits_how_many_templates_there_are(): void
    {
        $this->onPlan('starter');
        $version = $this->draftFor($this->lead())->load('itinerary.template');
        $this->assertSame(['used' => 0, 'of' => 3], $this->builder->room(), 'The ready-made plans are free.');
        foreach (['One', 'Two', 'Three'] as $nickname) {
            $this->builder->saveAsTemplate($version, ['nickname' => $nickname], $this->owner());
        }

        $this->expectException(UserFacing::class);
        $this->builder->saveAsTemplate($version, ['nickname' => 'One more'], $this->owner());
    }

    public function test_a_sent_itinerary_stays_on_record(): void
    {
        $version = $this->sent();
        $this->actingAs($this->owner())->delete(route('itineraries.destroy', $version->itinerary))->assertSessionHasErrors('form');
        $this->assertModelExists($version);
    }

    public function test_email_carries_the_plan_too(): void
    {
        Mail::fake();
        $version = $this->draftFor($this->lead(['email' => 'priya@example.com']));
        $message = $this->builder->send($version, Channel::Email, 'Here is your plan.', $this->owner());
        $this->assertSame('email', $message->conversation->channel->value);
        $this->assertSame("{$version->itinerary->ref}.pdf", $message->attachments[0]['name']);
    }
}
