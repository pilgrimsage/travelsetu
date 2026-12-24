<?php

namespace Tests\Feature\Workspace;

use App\Services\Leads\Funnel;
use Tests\TestCase;

/** What every page shares: search, the bell, small choices and the start page. */
class WorkspaceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp', 'razorpay');
    }

    public function test_search_finds_only_what_the_person_may_open(): void
    {
        $this->bookedTrip(lead: $this->lead(['name' => 'Bina Thomas', 'phone' => '+91 55500 66001']));
        $titles = fn (string $q) => collect($this->getJson(route('search', ['q' => $q]))->assertOk()->json('groups'))->pluck('title')->all();
        $this->actingAs($this->owner());
        $this->assertSame(['Leads', 'Customers', 'Trips'], $titles('bina'));
        $this->assertContains('Leads', $titles('5550066001'), 'A phone number is found however it is typed.');
        $this->assertSame([], $titles('%'));
        $this->assertSame([], $titles('%%%'));

        $this->actingAs($this->personWith('customers', 1));
        $this->assertSame(['Customers'], $titles('bina'));
        $this->getJson(route('lookup.leads', ['q' => 'bina']))->assertForbidden();
        $this->getJson(route('lookup.customers', ['q' => 'bina']))->assertOk()->assertJsonCount(1, 'items');
    }

    public function test_small_choices_follow_the_person(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner)->patch(route('preferences.update'), ['theme' => 'dark', 'favourites' => ['leads', 'inbox']])->assertSessionHasNoErrors();
        $this->patch(route('preferences.update'), ['menu' => 'icons']);
        $this->patch(route('preferences.update'), ['favourites' => ['nothing']])->assertSessionHasErrors();
        $this->assertEquals(['theme' => 'dark', 'favourites' => ['leads', 'inbox'], 'menu' => 'icons'], $this->owner()->preferences);
    }

    public function test_the_start_page_is_one_the_person_can_open(): void
    {
        $this->actingAs($this->owner())->get(route('home'))->assertRedirect(route('dashboard'));
        $this->actingAs($this->personWith('payments', 3))->get(route('home'))->assertRedirect(route('payments.index'));
        $this->actingAs($this->platformAdmin())->get(route('home'))->assertRedirect(route('platform.home'));
    }

    public function test_the_bell_counts_down_when_read(): void
    {
        $this->lead(['assigned_to' => $this->owner()->id])->update(['needs_human' => true, 'needs_human_reason' => 'Asked for a person']);
        $this->actingAs($this->owner());
        $items = $this->getJson(route('notifications.index'))->assertOk()->json('items');
        $this->assertNotEmpty($items);
        $this->postJson(route('notifications.read'), ['keys' => array_column($items, 'key')])->assertOk()->assertJson(['unread' => 0]);
    }

    public function test_the_funnel_can_be_shaped_and_put_back(): void
    {
        $first = app(Funnel::class)->lanes();
        $lane = array_key_first($first);
        $this->actingAs($this->owner())->put(route('funnel.update'), ['lanes' => [$lane => [['title' => 'Say hello', 'icon' => 'phone']]] + $first])->assertSessionHasNoErrors();
        $this->assertSame('Say hello', app(Funnel::class)->lanes()[$lane][0]['title']);
        $this->put(route('funnel.update'), ['lanes' => [$lane => [['title' => '']]]])->assertSessionHasErrors();
        $this->put(route('funnel.update'), ['lanes' => null])->assertSessionHasNoErrors();
        $this->assertSame($first, app(Funnel::class)->lanes());
        $this->actingAs($this->personWith('funnel', 2))->put(route('funnel.update'), ['lanes' => null])->assertForbidden();
    }

    public function test_a_page_that_is_not_there_says_so_in_our_own_look(): void
    {
        $this->actingAs($this->owner())->get('/nothing-here')->assertNotFound()->assertInertia(fn ($page) => $page->component('Error')->where('status', 404));
        $this->get(route('leads.show', 999999))->assertNotFound();
    }
}
