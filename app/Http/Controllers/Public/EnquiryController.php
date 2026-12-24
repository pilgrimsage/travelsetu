<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Integration;
use App\Services\Account\DigitalCard;
use App\Services\AfterSales\Reviews;
use App\Services\Leads\FormEnquiry;
use App\Support\Tenancy\PublicLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The enquiry form, on its own page or inside the agency's website. It answers
 * in JSON, because inside another website the browser keeps no session.
 */
class EnquiryController extends Controller
{
    public const HOTELS = ['3 Star', '3 Star Premium', '4 Star', '5 Star', 'Resort', 'Homestay', 'Houseboat'];

    public const TRIPS = ['Family', 'Honeymoon', 'Private', 'Group tour', 'Corporate', 'Solo'];

    public function __construct(private readonly PublicLink $links) {}

    public function show(Request $request, string $key): Response
    {
        $agency = $this->links->agency('form_key', $key);
        $friend = $this->friend($request);

        return Inertia::render('public/Enquiry', [
            'meta' => ['title' => "Plan your trip with {$agency->name}", 'description' => $agency->tagline ?? 'Tell us where you want to go. We write back with a plan.'],
            'formKey' => $key, 'open' => $this->isOpen(),
            // Sent back with the form, so the lead is linked to the ad, the click or the friend.
            'campaign' => $this->campaign($request)?->id, 'click' => $this->click($request), 'referral' => $friend ? $request->query('ref') : null, 'friend' => $friend?->firstName(), 'gift' => $friend ? (agency()->setting('aftersales.friend_gift') ?: null) : null,
            'hotels' => self::HOTELS, 'trips' => self::TRIPS,
        ]);
    }

    public function store(Request $request, string $key, FormEnquiry $enquiries, DigitalCard $card): JsonResponse
    {
        $this->links->agency('form_key', $key);
        abort_unless($this->isOpen(), 403, 'This form is closed. Please call or write to us.');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'phone' => ['required_without:email', 'nullable', 'string', 'max:30', 'regex:/^[+\d][\d\s()-]{6,}$/'], 'email' => ['nullable', 'email', 'max:255'],
            'destination' => ['required', 'string', 'max:120'], 'travel_date' => ['nullable', 'date_format:Y-m-d', 'after:today', 'before:+3 years'], 'nights' => ['nullable', 'integer', 'between:1,60'],
            'adults' => ['required', 'integer', 'between:1,200'], 'children' => ['nullable', 'integer', 'between:0,100'], 'trip_type' => ['nullable', Rule::in(self::TRIPS)], 'hotel_category' => ['nullable', Rule::in(self::HOTELS)],
            'budget_per_person' => ['nullable', 'numeric', 'between:0,99999999'], 'requests' => ['nullable', 'string', 'max:2000'], 'consent' => ['accepted'],
        ], [
            'name.required' => 'Type your name.', 'phone.required_without' => 'Give us a phone number or an email.', 'phone.regex' => 'This does not look like a phone number.', 'email.email' => 'This is not an email address.',
            'destination.required' => 'Tell us where you want to go.', 'travel_date.after' => 'Pick a day from tomorrow on.', 'consent.accepted' => 'Tick the box so we may write to you.',
        ]);

        // People never see this field. A program that fills in every field does.
        if (blank($request->input('company_website'))) {
            $click = $this->click($request);
            $enquiries->receive(collect($data)->except('consent')->all() + ($click ? ['ad_trace' => ['platform' => 'google_ads', 'click' => $click]] : []), $this->campaign($request), $this->friend($request));
        }

        return response()->json(['name' => $data['name'], 'whatsapp' => $card->whatsapp()]);
    }

    private function isOpen(): bool
    {
        return agency()->canWork() && Integration::for('website_form')?->status !== 'disconnected';
    }

    private function campaign(Request $request): ?Campaign
    {
        $id = $request->input('c');

        return is_scalar($id) && ctype_digit((string) $id) ? Campaign::query()->find((int) $id) : null;
    }

    /** Google adds this to the address of a page that an ad opens. With it we can tell Google later that this click booked. */
    private function click(Request $request): ?string
    {
        $id = $request->input('gclid');

        return is_string($id) && preg_match('/^[\w-]{8,300}$/', $id) === 1 ? $id : null;
    }

    /** The customer who passed the link on, when its signature is ours. */
    private function friend(Request $request): ?Customer
    {
        [$id, $signature] = explode('-', is_string($request->input('ref')) ? $request->input('ref') : '') + [1 => ''];
        $customer = ctype_digit($id) ? Customer::query()->find((int) $id) : null;

        return $customer !== null && hash_equals(Reviews::signature($customer), $signature) ? $customer : null;
    }
}
