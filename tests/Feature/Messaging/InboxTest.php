<?php

namespace Tests\Feature\Messaging;

use App\Enums\Channel;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Ai\InboxAssistant;
use App\Services\Messaging\Outbox;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** What people do in the inbox. */
class InboxTest extends TestCase
{
    private Conversation $chat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        $this->practise('whatsapp', 'email');
        $lead = $this->lead(['email' => 'priya@example.com']);
        $this->chat = app(Outbox::class)->open($lead, Channel::WhatsApp);
        $this->actingAs($this->owner());
    }

    private function lastOut(): Message
    {
        return Message::query()->where('direction', 'out')->latest('id')->firstOrFail();
    }

    public function test_a_file_reaches_the_traveller_through_a_signed_link(): void
    {
        $this->post(route('inbox.send', $this->chat), ['body' => 'Your voucher', 'files' => [UploadedFile::fake()->create('../../voucher.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
        $message = $this->lastOut();
        $this->assertSame(['Your voucher', 'voucher.pdf'], [$message->body, $message->attachments[0]['name']]);
        Storage::disk(config('travelsetu.private_disk'))->assertExists($message->attachments[0]['path']);
        $this->get(route('inbox.file', [$message->id, 0]))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('inbox.file', [$message->id, 5]))->assertNotFound();

        $link = URL::signedRoute('public.attachment', ['agency' => agency()->id, 'message' => $message->id, 'index' => 0]);
        auth()->logout();
        $this->get($link)->assertOk();
        $this->get(str_replace('signature=', 'signature=x', $link))->assertForbidden();

        $this->agency();
        $this->actingAs($this->owner())->get(route('inbox.file', [$message->id, 0]))->assertNotFound();
    }

    public function test_a_file_can_go_out_without_a_word(): void
    {
        $this->post(route('inbox.send', $this->chat), ['body' => '', 'files' => [UploadedFile::fake()->image('paro.jpg'), UploadedFile::fake()->create('voucher.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();

        $sent = Message::query()->where('direction', 'out')->latest('id')->limit(2)->get();
        $this->assertSame([['voucher.pdf', 'voucher.pdf'], ['paro.jpg', 'paro.jpg']], $sent->map(fn (Message $m) => [$m->body, $m->attachments[0]['name']])->all());
    }

    public function test_programs_and_empty_messages_are_refused(): void
    {
        $before = Message::query()->count();
        $this->post(route('inbox.send', $this->chat), ['body' => 'x', 'files' => [UploadedFile::fake()->create('run.exe', 5, 'application/x-msdownload')]])->assertSessionHasErrors('files.0');
        $this->post(route('inbox.send', $this->chat), ['body' => ''])->assertSessionHasErrors('body');
        $this->assertSame($before, Message::query()->count());
    }

    public function test_a_draft_is_sent_changed_or_thrown_away(): void
    {
        $draft = fn () => app(InboxAssistant::class)->suggest($this->chat->fresh());
        $first = $draft();
        $this->post(route('inbox.draft.approve', $first), ['body' => $first->body])->assertSessionHasNoErrors();
        $this->assertSame(['ai', $first->body], [$this->lastOut()->author, $this->lastOut()->body]);
        $this->assertNull(Message::query()->find($first->id));

        $this->post(route('inbox.draft.approve', $draft()), ['body' => 'My own words'])->assertSessionHasNoErrors();
        $this->assertSame(['user', 'My own words'], [$this->lastOut()->author, $this->lastOut()->body]);

        $third = $draft();
        $this->delete(route('inbox.draft.discard', $third))->assertSessionHasNoErrors();
        $this->assertNull(Message::query()->find($third->id));
        $this->delete(route('inbox.draft.discard', $this->lastOut()))->assertNotFound();
    }

    public function test_a_failed_message_can_be_tried_again(): void
    {
        $message = app(Outbox::class)->send($this->chat, 'Hello', 'user', $this->owner());
        $this->post(route('inbox.retry', $message))->assertNotFound();
        $message->update(['status' => 'failed', 'error' => 'No answer']);
        $this->post(route('inbox.retry', $message))->assertSessionHasNoErrors();
        $this->assertSame(['sent', null], [$message->fresh()->status, $message->fresh()->error]);
    }

    public function test_opening_a_chat_marks_it_read_for_people_who_answer(): void
    {
        $this->chat->update(['unread_count' => 2]);
        $this->actingAs($this->personWith('inbox', 1))->get(route('inbox', ['c' => $this->chat->id]))->assertOk();
        $this->assertSame(2, $this->chat->fresh()->unread_count);
        $this->post(route('inbox.send', $this->chat), ['body' => 'Hello'])->assertForbidden();

        $this->actingAs($this->personWith('inbox', 2))->get(route('inbox', ['c' => $this->chat->id]))->assertOk();
        $this->assertSame(0, $this->chat->fresh()->unread_count);
        $this->patch(route('inbox.update', $this->chat), ['unread' => true, 'is_starred' => true])->assertRedirect(route('inbox'));
        $this->assertSame([1, true], [$this->chat->fresh()->unread_count, $this->chat->fresh()->is_starred]);
    }

    public function test_a_chat_starts_on_a_channel_the_person_has(): void
    {
        $this->post(route('inbox.start'), ['lead_id' => $this->chat->lead_id, 'channel' => 'email'])->assertRedirect();
        $this->assertSame(1, Conversation::query()->where('channel', 'email')->count());
        $bare = $this->lead(['phone' => '+91 55500 77001', 'email' => null]);
        $this->post(route('inbox.start'), ['lead_id' => $bare->id, 'channel' => 'email'])->assertSessionHasErrors('form');
    }

    public function test_only_a_checker_lets_ai_answer_a_channel_alone(): void
    {
        $this->actingAs($this->personWith('inbox', 2))->patch(route('inbox.channel', 'whatsapp'), ['auto' => true])->assertForbidden();
        $this->actingAs($this->personWith('inbox', 3))->patch(route('inbox.channel', 'whatsapp'), ['auto' => true])->assertSessionHasNoErrors();
        $this->patch(route('inbox.channel', 'pigeon'), ['auto' => true])->assertNotFound();
        $this->onPlan('starter');
        $this->patch(route('inbox.update', $this->chat), ['ai_mode' => 'auto'])->assertSessionHasErrors('form');
    }

    public function test_calls_can_be_offered_from_the_chat(): void
    {
        $this->post(route('inbox.action', $this->chat), ['action' => 'slots'])->assertSessionHasNoErrors()->assertSessionHas('data', fn (array $data) => str_contains($data['text'], route('public.booking', agency()->form_key)));
        $this->assertSame(0, Message::query()->where('direction', 'out')->count(), 'A person reads it before it goes.');
        $this->post(route('inbox.action', $this->chat), ['action' => 'human', 'reason' => 'Wants to talk'])->assertSessionHasNoErrors();
        $this->assertSame([true, 'Wants to talk'], [$this->chat->fresh()->needs_human, $this->chat->fresh()->needs_human_reason]);
        $this->post(route('inbox.action', $this->chat), ['action' => 'resolved']);
        $this->assertFalse($this->chat->fresh()->needs_human);
    }

    public function test_the_page_knows_when_something_is_new(): void
    {
        $before = $this->getJson(route('inbox.poll'))->assertOk()->json('stamp');
        $this->assertSame($before, $this->getJson(route('inbox.poll'))->json('stamp'));
        $this->travel(5)->seconds();
        app(Outbox::class)->send($this->chat, 'Hello', 'user', $this->owner());
        $this->assertNotSame($before, $this->getJson(route('inbox.poll'))->json('stamp'));
    }
}
