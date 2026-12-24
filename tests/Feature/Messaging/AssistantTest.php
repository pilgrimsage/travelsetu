<?php

namespace Tests\Feature\Messaging;

use App\Ai\Agents\InboxWriter;
use App\Enums\Channel;
use App\Models\AiService;
use App\Models\AiUsage;
use App\Models\Automation;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Plan;
use App\Models\PriceItem;
use App\Services\Messaging\ChannelManager;
use App\Services\Messaging\Inbound;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/** What AI may say to a traveller by itself, and when a person has to look first. */
class AssistantTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp');
        app(ChannelManager::class)->setAutoReply(Channel::WhatsApp, true);
        PriceItem::query()->create(['name' => 'Bhutan 5N, 3 Star', 'category' => 'package', 'destination' => 'Bhutan', 'nights' => 5, 'hotel_category' => '3 Star', 'price' => 42000, 'unit' => 'person', 'status' => 'approved']);
        AiService::query()->where('key', 'chat')->first()->update(['api_key' => 'test-key', 'enabled' => true, 'rate' => 0.80]);
    }

    private function answers(string $reply, bool $needsHuman = false, string $reason = '', array $details = []): void
    {
        InboxWriter::fake([['reply' => $reply, 'needs_human' => $needsHuman, 'reason' => $reason, 'details' => $details]])->preventStrayPrompts();
    }

    private function receive(string $text): Conversation
    {
        return app(Inbound::class)->receive(Channel::WhatsApp, '915550041001', 'Ritu Agarwal', $text)->conversation->fresh();
    }

    private function reply(): ?Message
    {
        return Message::query()->where('direction', 'out')->latest('id')->first();
    }

    public function test_it_answers_by_itself_with_a_price_from_the_list(): void
    {
        $this->answers('For five nights in Bhutan it is ₹42,000 per person. Which dates suit you?', details: ['destination' => 'Bhutan', 'nights' => 5]);
        $chat = $this->receive('How much is Bhutan for 5 nights?');

        $this->assertSame(['ai', 'sent'], [$this->reply()->author, $this->reply()->status]);
        $this->assertFalse($chat->needs_human);
        $this->assertSame(5, $chat->lead->nights);
        $this->assertSame(0.8, (float) AiUsage::query()->where('service', 'chat')->sole()->cost);
    }

    public function test_a_price_that_is_not_in_the_list_waits_for_a_person(): void
    {
        $this->answers('For you, a special price of ₹35,000 per person!');
        $chat = $this->receive('Give me your best price for Bhutan');

        $this->assertSame('draft', $this->reply()->status);
        $this->assertSame([35000], array_map(intval(...), $this->reply()->meta['prices']));
        $this->assertTrue($chat->needs_human);
        $this->assertStringContainsString('not in your price list', $chat->needs_human_reason);
    }

    public function test_it_hands_over_when_it_is_not_sure(): void
    {
        $this->answers('I am sorry to hear that. A colleague calls you today.', true, 'The traveller is upset');
        $chat = $this->receive('My last trip with you was terrible, I want a refund');

        $this->assertSame('draft', $this->reply()->status);
        $this->assertSame('The traveller is upset', $chat->needs_human_reason);
    }

    public function test_it_only_drafts_when_the_plan_or_the_team_says_so(): void
    {
        $this->onPlan('starter');
        $this->answers('Bhutan is lovely in April. Which dates suit you?');
        $this->receive('Hello');

        $this->assertSame('draft', $this->reply()->status);
    }

    public function test_it_stays_quiet_when_the_rule_is_off(): void
    {
        Automation::query()->where('key', 'first_reply')->update(['enabled' => false]);
        InboxWriter::fake()->preventStrayPrompts();
        $this->receive('Hello');

        $this->assertNull($this->reply());
        InboxWriter::assertNeverPrompted();
    }

    public function test_it_stops_when_the_months_replies_are_used_up(): void
    {
        Plan::query()->whereKey(agency()->plan_id)->update(['limits' => ['ai_replies' => 1] + agency()->plan->limits]);
        $this->enter(agency());
        $this->answers('Hello, which dates suit you?');
        $this->receive('Hello');
        $chat = $this->receive('Are you there?');

        $this->assertSame(1, AiUsage::query()->where('service', 'chat')->count());
        $this->assertStringContainsString('used up', $chat->needs_human_reason);
    }

    public function test_two_machines_do_not_talk_to_each_other_all_night(): void
    {
        $this->answers('Which dates suit you?');
        $chat = $this->receive('Hello');
        foreach (range(1, 19) as $i) {
            $chat->messages()->create(['direction' => 'out', 'author' => 'ai', 'body' => "Answer {$i}", 'status' => 'sent']);
        }
        $last = $this->reply()->id;
        $chat = $this->receive('This is an automatic message.');

        $this->assertSame($last, $this->reply()->id);
        $this->assertTrue($chat->needs_human);

        $this->travel(61)->minutes();
        $this->answers('Good to hear from you.');
        $chat->update(['needs_human' => false]);
        $this->receive('Hello again');
        $this->assertSame('Good to hear from you.', $this->reply()->body);
    }

    public function test_a_provider_that_is_down_never_leaves_the_traveller_alone(): void
    {
        InboxWriter::fake(fn () => throw new RuntimeException('Overloaded'));
        $chat = $this->receive('Hello');

        $this->assertSame('draft', $this->reply()->status);
        $this->assertTrue($chat->needs_human);
        $this->assertNotNull(AiService::query()->where('key', 'chat')->first()->last_error);
    }

    public function test_the_key_is_stored_encrypted_and_never_shown(): void
    {
        $this->assertStringNotContainsString('test-key', (string) DB::table('ai_services')->where('key', 'chat')->value('api_key'));
        $this->actingAs($this->owner())->get(route('settings.show', 'ai'))->assertOk()->assertDontSee('test-key');
    }
}
