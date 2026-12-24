<?php

namespace App\Http\Controllers\App;

use App\Enums\Channel;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Services\Messaging\Inbound;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Plays the traveller's side while no real account is connected. The routes
 * answer 404 when TRAVELSETU_SANDBOX_TOOLS is off.
 */
class SandboxController extends Controller
{
    /** A message from a traveller, as if it had come in by webhook. */
    public function message(Request $request, Inbound $inbound): RedirectResponse
    {
        abort_unless(config('travelsetu.sandbox_tools'), 404);
        $data = $request->validate([
            'conversation_id' => ['nullable', 'integer', 'exists:conversations,id'],
            'channel' => ['required_without:conversation_id', Rule::in(array_map(fn (Channel $c) => $c->value, Channel::inbox()))],
            'address' => ['required_without:conversation_id', 'nullable', 'string', 'max:120'],
            'name' => ['nullable', 'string', 'max:120'],
            'body' => ['required', 'string', 'max:2000'],
        ]);

        if (isset($data['conversation_id'])) {
            $chat = Conversation::query()->findOrFail($data['conversation_id']);
            [$channel, $address, $name] = [$chat->channel, $chat->external_id, $chat->contact_name];
        } else {
            $channel = Channel::from($data['channel']);
            $address = $channel === Channel::WhatsApp ? Phone::normalise($data['address']) : mb_strtolower(trim($data['address']));
            $name = $data['name'] ?? null;
            if (! $address || ($channel === Channel::Email && ! filter_var($address, FILTER_VALIDATE_EMAIL))) {
                throw ValidationException::withMessages(['address' => $channel === Channel::Email ? 'Write an email address.' : 'Write a phone number with its country code.']);
            }
        }
        $message = $inbound->receive($channel, $address, $name, $data['body']);

        return redirect()->route('inbox', ['c' => $message->conversation_id])->with('success', 'The message came in.');
    }

    /** The traveller opened everything we sent. */
    public function read(Request $request): RedirectResponse
    {
        abort_unless(config('travelsetu.sandbox_tools'), 404);
        $data = $request->validate(['conversation_id' => ['required', 'integer', 'exists:conversations,id']]);
        Conversation::query()->findOrFail($data['conversation_id'])->messages()
            ->where('direction', 'out')->whereIn('status', ['sent', 'delivered'])->update(['status' => 'read', 'read_at' => now()]);

        return $this->done('They have read your messages.');
    }
}
