<?php

namespace App\Http\Controllers\Account;

use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BusinessDocument;
use App\Models\Customer;
use App\Models\Lead;
use App\Services\Account\Sharing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Sends the card, business papers or bank details to leads, customers or someone new. */
class ShareController extends Controller
{
    public function __invoke(Request $request, Sharing $sharing): RedirectResponse
    {
        $data = $request->validate([
            'what' => ['required', Rule::in(['card', 'qr', 'documents', 'bank'])], 'note' => ['required', 'string', 'max:600'],
            'documents' => ['required_if:what,documents', 'array', 'max:10'], 'documents.*' => ['integer'], 'bank' => ['required_if:what,bank', 'nullable', 'integer'],
            'leads' => ['array', 'max:50'], 'leads.*' => ['integer', 'distinct'], 'customers' => ['array', 'max:50'], 'customers.*' => ['integer', 'distinct'],
            'outsider' => ['nullable', 'array'], 'outsider.channel' => ['required_with:outsider', Rule::in(['whatsapp', 'email'])], 'outsider.name' => ['nullable', 'string', 'max:120'],
            'outsider.address' => ['required_with:outsider', 'string', 'max:255', ...($request->input('outsider.channel') === 'email' ? ['email'] : [])],
        ], ['note.required' => 'Write a short line first.', 'outsider.address.required_with' => 'Type a number or an email.', 'outsider.address.email' => 'This is not an email address.']);

        $people = [...Lead::query()->findMany($data['leads'] ?? []), ...Customer::query()->findMany($data['customers'] ?? [])];
        if ($people === [] && empty($data['outsider'])) {
            throw new UserFacing('Choose who gets it first.');
        }

        $parcel = match ($data['what']) {
            'card', 'qr' => $sharing->cardParcel($data['note'], $data['what'] === 'qr'),
            'documents' => $this->documents($request, $sharing, $data),
            'bank' => $this->bank($request, $sharing, $data),
        };
        $result = $sharing->send($parcel, $people, $data['outsider'] ?? null, $request->user());
        if ($result['sent'] === 0) {
            throw new UserFacing(implode(' ', $result['problems']));
        }

        return $this->done("Sent to {$result['sent']} ".Str::plural('person', $result['sent']).'.')->with('error', $result['problems'] ? 'Not sent to '.implode(' ', $result['problems']) : null);
    }

    private function documents(Request $request, Sharing $sharing, array $data): array
    {
        $documents = BusinessDocument::query()->findMany($data['documents']);
        if ($documents->isEmpty()) {
            throw new UserFacing('Choose a document first.');
        }
        // A private paper, such as a PAN card, can be misused.
        if ($documents->contains('is_shared', false) && ! $request->user()->canOpen('settings', 3)) {
            throw new UserFacing('One of these is marked private. Ask someone with checker rights on Settings to send it.');
        }

        return $sharing->documentParcel($data['note'], $documents);
    }

    private function bank(Request $request, Sharing $sharing, array $data): array
    {
        abort_unless($request->user()->canOpen('payments', 2) || $request->user()->canOpen('settings', 3), 403);

        return $sharing->bankParcel($data['note'], BankAccount::query()->findOrFail($data['bank']));
    }
}
