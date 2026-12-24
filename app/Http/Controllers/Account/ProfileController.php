<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\BusinessDocument;
use App\Models\Integration;
use App\Models\ShareEvent;
use App\Services\Account\DigitalCard;
use App\Support\Images;
use App\Support\Qr;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The Account page. Each tab has a method of the same name that loads it. */
class ProfileController extends Controller
{
    /** Which right opens a tab. Everyone has a profile and may send the digital card. */
    private const TABS = ['profile' => null, 'business' => ['settings'], 'card' => null, 'legal' => ['settings', 'payments'], 'payouts' => ['settings', 'payments']];

    private const COUNTRIES = ['IN' => 'India', 'NP' => 'Nepal', 'BT' => 'Bhutan', 'LK' => 'Sri Lanka', 'BD' => 'Bangladesh', 'AE' => 'United Arab Emirates', 'SG' => 'Singapore', 'TH' => 'Thailand', 'ID' => 'Indonesia', 'MY' => 'Malaysia', 'GB' => 'United Kingdom', 'US' => 'United States', 'AU' => 'Australia'];

    public function show(Request $request, ?string $tab = null): Response
    {
        $tab ??= 'profile';
        $tabs = array_keys(array_filter(self::TABS, fn (?array $pages) => $pages === null || collect($pages)->contains(fn (string $page) => $request->user()->canOpen($page))));
        abort_unless(array_key_exists($tab, self::TABS), 404);
        abort_unless(in_array($tab, $tabs, true), 403);

        return Inertia::render('account/Show', ['tab' => $tab, 'tabs' => $tabs, 'desk' => fn () => app()->call([$this, $tab])]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $isNewEmail = $request->input('email') !== $user->email;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30', 'regex:/^[+\d][\d\s()-]{6,}$/'],
            'language' => ['nullable', 'string', 'max:40'], 'speciality' => ['nullable', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'current_password' => $isNewEmail ? ['required', 'current_password:web'] : ['nullable'],
        ], ['email.unique' => 'Another account already uses this email.', 'phone.regex' => 'This does not look like a phone number.', 'current_password.*' => 'Type your current password to change the email.']);

        $user->update(collect($data)->except('email', 'current_password')->all());
        if ($isNewEmail) {
            $user->changeEmail($data['email']);
        }

        return $user->hasVerifiedEmail() ? $this->done('Saved.')
            : redirect()->route('verification.notice', status: 303)->with('success', 'Saved. We sent a link to your new address.');
    }

    public function photo(Request $request): RedirectResponse
    {
        $request->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096']], ['photo.max' => 'The photo can be up to 4 MB.', 'photo.mimes' => 'Use a JPG, PNG or WebP picture.']);
        $user = $request->user();
        $old = $user->photo_path;
        $user->update(['photo_path' => Images::store($request->file('photo'), 'people')]);
        $old && Storage::disk('public')->delete($old);

        return $this->done('Your photo is saved.');
    }

    public function removePhoto(Request $request): RedirectResponse
    {
        $user = $request->user();
        $user->photo_path && Storage::disk('public')->delete($user->photo_path);
        $user->update(['photo_path' => null]);

        return $this->done('Photo removed.');
    }

    /** Sign out the other phones and computers. */
    public function endSessions(Request $request): RedirectResponse
    {
        $request->validate(['password' => ['required', 'current_password:web']], ['password.*' => 'This is not your current password.']);
        $request->user()->signOutEverywhere($request->session()->getId());

        return $this->done('Signed out everywhere else.');
    }

    public function profile(Request $request): array
    {
        $user = $request->user();

        return [
            'user' => $user->only(['name', 'email', 'phone', 'language', 'speciality']) + ['photo' => $user->photoUrl(), 'role' => $user->role->name],
            'two_factor' => $user->twoFactorState(),
            'other_devices' => DB::table(config('session.table'))->where('user_id', $user->id)->where('id', '<>', $request->session()->getId())->where('last_activity', '>=', now()->subMinutes(config('session.lifetime'))->getTimestamp())->count(),
        ];
    }

    public function business(): array
    {
        return [
            'business' => agency()->only(['name', 'tagline', 'website', 'support_email', 'support_phone', 'address_line', 'city', 'state', 'postal_code', 'country', 'timezone']),
            'logo' => Images::url(agency()->logo_path), 'countries' => self::COUNTRIES, 'timezones' => DateTimeZone::listIdentifiers(),
        ];
    }

    public function card(DigitalCard $card): array
    {
        return [
            'tagline' => agency()->tagline, 'kinds' => DigitalCard::KINDS, 'max_links' => DigitalCard::MAX_LINKS, 'preview' => $card->present(), 'url' => $card->url(), 'qr' => Qr::svg($card->url()), 'numbers' => $card->numbers(),
            'shared_documents' => BusinessDocument::query()->where('is_shared', true)->count(),
        ] + $card->settings();
    }

    public function legal(Request $request): array
    {
        $sent = ShareEvent::query()->where('subject', 'document')->where('kind', 'sent')->groupBy('subject_id')->selectRaw('subject_id, count(*) as n')->pluck('n', 'subject_id');

        return [
            'legal' => agency()->only(['business_type', 'gstin', 'pan', 'udyam', 'iata', 'iato', 'taai']), 'types' => BusinessDocument::TYPES,
            'documents' => BusinessDocument::query()->orderBy('name')->get()->map(fn (BusinessDocument $d) => $d->only(['id', 'name', 'type', 'mime', 'size', 'is_shared', 'created_at']) + ['link' => $d->is_shared ? route('public.document', $d->share_token) : null, 'sent' => (int) ($sent[$d->id] ?? 0)]),
        ];
    }

    public function payouts(): array
    {
        return [
            'banks' => BankAccount::query()->orderByDesc('is_primary')->orderBy('id')->get(['id', 'label', 'bank_name', 'account_name', 'account_last4', 'ifsc', 'branch', 'is_primary']),
            'gateway' => Integration::for('razorpay')->status,
        ];
    }
}
