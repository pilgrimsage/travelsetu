<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Services\Account\DigitalCard;
use App\Services\Activity;
use App\Support\Download;
use App\Support\Images;
use App\Support\Qr;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** The agency's own details, its logo and its digital card. */
class BusinessController extends Controller
{
    /** "part" says which form was sent: the address or the legal numbers. */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->input('part') === 'legal' ? $this->legal($request) : $this->address($request);
        agency()->update($data);
        Activity::log('business.changed', "{$request->user()->name} changed the business details.", properties: ['fields' => array_keys(agency()->getChanges())]);

        return $this->done('Saved.');
    }

    public function logo(Request $request): RedirectResponse
    {
        $request->validate(['logo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:4096']], ['logo.max' => 'The logo can be up to 4 MB.', 'logo.mimes' => 'Use a JPG, PNG or WebP picture.']);
        $old = agency()->logo_path;
        agency()->update(['logo_path' => Images::store($request->file('logo'), 'logo', keepTransparency: true)]);
        $old && Storage::disk('public')->delete($old);

        return $this->done('Your logo is saved. New papers use it at once.');
    }

    public function removeLogo(): RedirectResponse
    {
        agency()->logo_path && Storage::disk('public')->delete(agency()->logo_path);
        agency()->update(['logo_path' => null]);

        return $this->done('Logo removed.');
    }

    public function card(Request $request, DigitalCard $card): RedirectResponse
    {
        $data = $request->validate([
            'tagline' => ['nullable', 'string', 'max:160'], 'owner_name' => ['nullable', 'string', 'max:120'], 'show_documents' => ['required', 'boolean'],
            'links' => ['present', 'array', 'max:'.DigitalCard::MAX_LINKS], 'links.*.key' => ['required', Rule::in(array_keys(DigitalCard::KINDS))],
            'links.*.url' => ['required', 'string', 'max:300'], 'links.*.on' => ['required', 'boolean'], 'links.*.label' => ['nullable', 'string', 'max:40'],
        ], ['links.*.url.required' => 'Paste the link or remove this line.']);

        agency()->update(['tagline' => $data['tagline'], 'card' => ['owner_name' => $data['owner_name'], 'show_documents' => (bool) $data['show_documents'], 'links' => $card->clean($data['links'])]]);

        return $this->done('Saved. Your card shows it at once.');
    }

    /** The QR code of the digital card as a picture to print. */
    public function qr(DigitalCard $card): Response
    {
        return Download::png(Qr::png($card->url(), 1200), 'qr-'.agency()->slug.'.png');
    }

    private function address(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'], 'website' => ['nullable', 'url:http,https', 'max:200'], 'support_email' => ['nullable', 'email', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:30', 'regex:/^[+\d][\d\s()-]{6,}$/'], 'address_line' => ['nullable', 'string', 'max:200'], 'city' => ['nullable', 'string', 'max:80'],
            'state' => ['nullable', 'string', 'max:80'], 'postal_code' => ['nullable', 'string', 'max:12'], 'country' => ['required', 'string', 'size:2', 'alpha', 'uppercase'], 'timezone' => ['required', 'timezone:all'],
        ], ['website.url' => 'Paste the full address, with https://.', 'support_phone.regex' => 'This does not look like a phone number.']);
    }

    private function legal(Request $request): array
    {
        $request->merge(collect(['gstin', 'pan', 'udyam'])->mapWithKeys(fn (string $key) => [$key => ($value = strtoupper(preg_replace('/\s+/', '', (string) $request->input($key)))) === '' ? null : $value])->all());
        $isIndian = agency()->country === 'IN';

        return $request->validate([
            'business_type' => ['nullable', 'string', 'max:40'],
            'gstin' => ['nullable', 'string', 'max:20', ...($isIndian ? ['regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z\d]Z[A-Z\d]$/'] : [])],
            'pan' => ['nullable', 'string', 'max:20', ...($isIndian ? ['regex:/^[A-Z]{5}\d{4}[A-Z]$/'] : [])],
            'udyam' => ['nullable', 'string', 'max:30'], 'iata' => ['nullable', 'string', 'max:40'], 'iato' => ['nullable', 'string', 'max:40'], 'taai' => ['nullable', 'string', 'max:40'],
        ], ['gstin.regex' => 'A GSTIN has 15 characters, like 22AAAAA0000A1Z5.', 'pan.regex' => 'A PAN has 10 characters, like AAAAA0000A.']);
    }
}
