<?php

namespace Tests\Feature\Messaging;

use App\Models\Integration;
use App\Models\Message;
use App\Models\TravellerDocument;
use App\Services\Messaging\IncomingFiles;
use App\Services\Messaging\SendFailed;
use App\Services\Webhooks\MetaEvents;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Photos, papers and voice notes that travellers send in a chat. */
class IncomingFilesTest extends TestCase
{
    private const PHONE = '915550041001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->agency();
        foreach (['whatsapp' => ['phone_number_id' => '100'], 'facebook' => ['page_id' => '300'], 'instagram' => ['account_id' => '400']] as $provider => $open) {
            Integration::for($provider)->update(['status' => 'connected', 'credentials' => $open + ['access_token' => 'token-1'], 'config' => $open]);
        }
    }

    private function picture(string $as = 'jpeg'): string
    {
        $image = imagecreatetruecolor(20, 12);
        ob_start();
        $as === 'png' ? imagepng($image) : imagejpeg($image);

        return (string) ob_get_clean();
    }

    /** Meta first gives a link for the id, then the file behind the link. */
    private function metaHolds(string $bytes): void
    {
        Http::fake([
            'graph.facebook.com/*/5551*' => Http::response(['url' => 'https://lookaside.fbsbx.com/whatsapp_business/attachments/?mid=1', 'mime_type' => 'image/jpeg']),
            'lookaside.fbsbx.com/*' => Http::response($bytes),
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']], 'message_id' => 'm.out']),
        ]);
    }

    private function whatsapp(string $type, array $content, string $id = 'wamid.1'): Message
    {
        app(MetaEvents::class)->whatsapp(['contacts' => [['wa_id' => self::PHONE, 'profile' => ['name' => 'Ritu Agarwal']]], 'messages' => [['from' => self::PHONE, 'id' => $id, 'type' => $type, $type => $content]]]);

        return Message::query()->where('provider_message_id', $id)->sole();
    }

    private function messenger(array $attachments): Message
    {
        app(MetaEvents::class)->page('facebook', ['sender' => ['id' => '77'], 'message' => ['mid' => 'm.1', 'attachments' => $attachments]]);

        return Message::query()->where('provider_message_id', 'm.1')->sole();
    }

    public function test_a_photo_is_fetched_with_the_agencys_token_and_kept(): void
    {
        $this->metaHolds($this->picture());
        $message = $this->whatsapp('image', ['id' => '5551', 'mime_type' => 'image/jpeg', 'caption' => 'Our passports for Bhutan']);
        $file = $message->attachments[0];

        $this->assertSame(['Our passports for Bhutan', 'Photo.jpg', 'image/jpeg', $this->picture()], [$message->body, $file['name'], $file['mime'], Storage::disk(config('travelsetu.private_disk'))->get($file['path'])]);
        $this->assertArrayNotHasKey('source', $file);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'lookaside.fbsbx.com') && $request->hasHeader('Authorization', 'Bearer token-1'));

        $this->actingAs($this->owner())->get(route('inbox.file', [$message, 0]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->personWith('inbox', 0))->get(route('inbox.file', [$message, 0]))->assertForbidden();
    }

    public function test_a_voice_note_waits_for_a_person_because_ai_cannot_hear_it(): void
    {
        $this->metaHolds("OggS\0\2".str_repeat("\0", 20)."\1\x13OpusHead\1\1".str_repeat("\0", 40));
        $message = $this->whatsapp('audio', ['id' => '5551', 'mime_type' => 'audio/ogg; codecs=opus', 'voice' => true]);

        $this->assertNull($message->body);
        $this->assertStringStartsWith('Voice note', $message->attachments[0]['name']);
        $this->assertTrue($message->conversation->needs_human);
        $this->assertSame(0, $message->conversation->messages()->where('direction', 'out')->count());

        // iPhones play a sound only when they can fetch it in pieces.
        $this->actingAs($this->owner())->get(route('inbox.file', [$message, 0]), ['Range' => 'bytes=0-3'])->assertStatus(206)
            ->assertHeader('Content-Range', 'bytes 0-3/'.$message->attachments[0]['size'])->assertHeader('Content-Type', 'audio/ogg');
    }

    public function test_a_thumbs_up_is_shown_and_not_answered(): void
    {
        Http::fake();
        $message = $this->whatsapp('reaction', ['message_id' => 'wamid.0', 'emoji' => '👍']);
        $this->assertSame('Reacted with 👍', $message->body);
        $this->assertSame(1, $message->conversation->messages()->count());
        Http::assertNothingSent();
    }

    public function test_a_file_that_could_carry_a_script_never_opens_in_the_browser(): void
    {
        $this->metaHolds('<!DOCTYPE html><html><script>alert(1)</script></html>');
        $message = $this->whatsapp('document', ['id' => '5551', 'mime_type' => 'application/pdf', 'filename' => 'visa.html']);

        $response = $this->actingAs($this->owner())->get(route('inbox.file', [$message, 0]))->assertOk()->assertHeader('Content-Type', 'application/octet-stream');
        $this->assertStringStartsWith('attachment', $response->headers->get('Content-Disposition'));
    }

    public function test_links_that_do_not_lead_to_meta_are_never_followed(): void
    {
        Http::fake();
        $message = $this->messenger(array_map(fn (string $url) => ['type' => 'image', 'payload' => ['url' => $url]], [
            'https://169.254.169.254/latest/meta-data/', 'http://scontent.xx.fbcdn.net/a.jpg', 'https://evilfbcdn.net/a.jpg', 'https://fbcdn.net.evil.example/a.jpg', 'file:///etc/passwd',
        ]));

        Http::assertNothingSent();
        $this->assertCount(5, array_filter(array_column($message->attachments, 'problem')));
    }

    public function test_messenger_files_come_from_their_link_and_shared_posts_stay_links(): void
    {
        Http::fake(['scontent.xx.fbcdn.net/*' => Http::response($this->picture('png')), 'graph.facebook.com/*' => Http::response(['message_id' => 'm.out'])]);
        $message = $this->messenger([['type' => 'image', 'payload' => ['url' => 'https://scontent.xx.fbcdn.net/v/a.png?x=1']], ['type' => 'ig_reel', 'payload' => ['url' => 'https://www.instagram.com/reel/1']]]);

        $this->assertSame(['Photo.png', 'image/png'], [$message->attachments[0]['name'], $message->attachments[0]['mime']]);
        $this->assertSame('[Shared ig reel] https://www.instagram.com/reel/1', $message->body);
    }

    public function test_a_short_outage_is_tried_again_and_a_long_one_is_shown(): void
    {
        $chat = $this->lead(['phone' => '+91 55500 41001'])->conversations()->first();
        $message = $chat->messages()->create(['direction' => 'in', 'author' => 'traveller', 'status' => 'received', 'attachments' => [IncomingFiles::waiting('image', ['id' => '5551'], null, 'image/jpeg')]]);
        Http::fake(['graph.facebook.com/*' => Http::response(['url' => 'https://lookaside.fbsbx.com/a']), 'lookaside.fbsbx.com/*' => Http::sequence()->push('', 503)->push('', 503)]);

        try {
            app(IncomingFiles::class)->collect($message);
            $this->fail('It should be tried again.');
        } catch (SendFailed $e) {
            $this->assertTrue($e->canRetry);
        }
        $this->assertArrayHasKey('source', $message->fresh()->attachments[0]);

        app(IncomingFiles::class)->collect($message, isLastTry: true);
        $this->assertStringContainsString('503', $message->fresh()->attachments[0]['problem']);
    }

    public function test_a_passport_photo_goes_from_the_chat_to_the_travel_papers(): void
    {
        $lead = $this->lead(['phone' => '+91 55500 41001', 'name' => 'Ritu Agarwal']);
        $trip = $this->bookedTrip(lead: $lead);
        $this->metaHolds($this->picture());
        $message = $this->whatsapp('image', ['id' => '5551', 'mime_type' => 'image/jpeg']);
        $this->assertSame($lead->id, $message->conversation->lead_id);
        $traveller = $trip->travellers()->first();
        $url = route('documents.papers.save', [$trip, $traveller]);

        $this->actingAs($this->owner())->get(route('inbox', ['c' => $message->conversation_id]))->assertInertia(fn ($page) => $page->where('open.papers.travellers.0.id', $traveller->id)->where('open.messages', fn ($all) => $all->last()['files'][0]['mime'] === 'image/jpeg'));
        $this->post($url, ['type' => 'passport', 'number' => 'M1234567', 'message_id' => $message->id, 'index' => 0, 'status' => 'received'])->assertSessionHasNoErrors()->assertRedirect();

        $paper = TravellerDocument::query()->where('traveller_id', $traveller->id)->where('type', 'passport')->sole();
        $disk = Storage::disk(config('travelsetu.private_disk'));
        $this->assertSame(['received', $this->picture()], [$paper->status, $disk->get($paper->path)]);
        $this->assertNotSame($message->attachments[0]['path'], $paper->path);
        $this->assertTrue($disk->exists($message->attachments[0]['path']));

        // Somebody else's photo can't be filed under this trip.
        $other = $this->lead(['phone' => '+91 55500 41002'])->conversations()->first()->messages()->create(['direction' => 'in', 'author' => 'traveller', 'status' => 'received', 'attachments' => $message->attachments]);
        $this->post($url, ['type' => 'visa', 'message_id' => $other->id, 'index' => 0])->assertNotFound();
        $this->actingAs($this->personWith('documents', 1))->post($url, ['type' => 'visa', 'message_id' => $message->id, 'index' => 0])->assertForbidden();
    }
}
