<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Services\Activity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Bank accounts travellers can pay into. A changed account number is how most
 * payment fraud works, so every change asks for the password and is logged.
 */
class BankAccountController extends Controller
{
    /** The full details, only when a person asks to see them. */
    public function show(BankAccount $bank): JsonResponse
    {
        return response()->json(['number' => $bank->account_number, 'text' => agency()->name."\n".$bank->asText()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->check($request);
        $bank = BankAccount::query()->create([...$data, 'is_primary' => BankAccount::query()->where('is_primary', true)->doesntExist()]);
        Activity::log('bank.added', "{$request->user()->name} added the bank account ending in {$bank->account_last4}.", $bank);

        return $this->done('The account is saved.');
    }

    public function update(Request $request, BankAccount $bank): RedirectResponse
    {
        if ($request->boolean('make_primary')) {
            DB::transaction(function () use ($bank) {
                BankAccount::query()->where('id', '<>', $bank->id)->update(['is_primary' => false]);
                $bank->update(['is_primary' => true]);
            });
            Activity::log('bank.primary', "{$request->user()->name} made the account ending in {$bank->account_last4} the main one.", $bank);

            return $this->done('Travellers now see this account.');
        }

        $before = $bank->account_last4;
        // An empty number means "keep the one you have".
        $bank->update(array_filter($this->check($request, $bank), fn ($value, $key) => $key !== 'account_number' || filled($value), ARRAY_FILTER_USE_BOTH));
        Activity::log('bank.changed', "{$request->user()->name} changed the bank account ending in {$before}".($before === $bank->account_last4 ? '.' : ". It now ends in {$bank->account_last4}."), $bank);

        return $this->done('Saved.');
    }

    public function destroy(Request $request, BankAccount $bank): RedirectResponse
    {
        $bank->delete();
        if ($bank->is_primary) {
            BankAccount::query()->oldest('id')->first()?->update(['is_primary' => true]);
        }
        Activity::log('bank.removed', "{$request->user()->name} removed the bank account ending in {$bank->account_last4}.");

        return $this->done('The account is removed.');
    }

    private function check(Request $request, ?BankAccount $bank = null): array
    {
        $request->merge(['account_number' => preg_replace('/[\s-]+/', '', (string) $request->input('account_number')) ?: null, 'ifsc' => strtoupper(trim((string) $request->input('ifsc'))) ?: null]);

        return $request->validate([
            'label' => ['nullable', 'string', 'max:60'], 'bank_name' => ['required', 'string', 'max:120'], 'account_name' => ['required', 'string', 'max:120'],
            'account_number' => [$bank ? 'nullable' : 'required', 'string', 'regex:/^[A-Za-z0-9]{6,34}$/'],
            'ifsc' => ['nullable', 'string', agency()->country === 'IN' ? 'regex:/^[A-Z]{4}0[A-Z0-9]{6}$/' : 'max:20'], 'branch' => ['nullable', 'string', 'max:120'],
        ], ['account_number.regex' => 'An account number has 6 to 34 letters or digits.', 'account_number.required' => 'Type the account number.', 'ifsc.regex' => 'An IFSC has 11 characters, like HDFC0000123.', 'bank_name.required' => 'Type the name of the bank.', 'account_name.required' => 'Type the name on the account.']);
    }
}
