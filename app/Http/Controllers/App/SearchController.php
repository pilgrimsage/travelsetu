<?php

namespace App\Http\Controllers\App;

use App\Enums\Page;
use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Itinerary;
use App\Models\Lead;
use App\Models\Trip;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The search box at the top of every page. A person only finds records on the
 * pages their role can open.
 */
class SearchController extends Controller
{
    private const EACH = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $text = trim((string) $request->query('q'));
        if (mb_strlen($text) < 2) {
            return response()->json(['groups' => []]);
        }

        $like = '%'.addcslashes(mb_substr($text, 0, 80), '%_\\').'%';
        $phone = Phone::normalise($text);
        $groups = [];

        foreach ($this->sources($like, $phone) as [$page, $title, $rows]) {
            if ($request->user()->accessLevel($page)->value === 0) {
                continue;
            }
            $items = $rows();
            if ($items !== []) {
                $groups[] = ['title' => $title, 'items' => $items];
            }
        }

        return response()->json(['groups' => $groups]);
    }

    /** @return array<int, array{0: Page, 1: string, 2: callable(): array}> */
    private function sources(string $like, ?string $phone): array
    {
        $person = fn ($q) => $q->where(fn ($q) => $q->where('name', 'ilike', $like)->orWhere('email', 'ilike', $like)->when($phone, fn ($q) => $q->orWhere('phone_norm', $phone)));

        return [
            [Page::Leads, 'Leads', fn () => $person(Lead::query())->orWhere('ref', 'ilike', $like)->orWhere('destination', 'ilike', $like)->latest('id')->limit(self::EACH)->get()
                ->map(fn (Lead $l) => ['title' => $l->name, 'text' => trim("{$l->ref}, {$l->destination}", ', '), 'badge' => $l->status->label(), 'url' => route('leads.show', $l)])->all()],
            [Page::Customers, 'Customers', fn () => $person(Customer::query())->latest('id')->limit(self::EACH)->get()
                ->map(fn (Customer $c) => ['title' => $c->name, 'text' => $c->phone ?? $c->email, 'badge' => null, 'url' => route('customers.show', $c)])->all()],
            [Page::Bookings, 'Trips', fn () => Trip::query()->with('customer:id,name')->where(fn ($q) => $q->where('title', 'ilike', $like)->orWhere('ref', 'ilike', $like)->orWhereHas('customer', fn ($q) => $q->where('name', 'ilike', $like)))
                ->latest('id')->limit(self::EACH)->get()
                ->map(fn (Trip $t) => ['title' => $t->title, 'text' => "{$t->ref}, {$t->customer->name}, {$t->starts_on->format('j M Y')}", 'badge' => $t->status->label(), 'url' => route('bookings.show', $t)])->all()],
            [Page::Payments, 'Payments', fn () => Invoice::query()->with('customer:id,name')->whereNotNull('trip_id')->where('number', 'ilike', $like)->latest('id')->limit(self::EACH)->get()
                ->map(fn (Invoice $i) => ['title' => $i->number, 'text' => "{$i->customer?->name}, ".agency()->money($i->amount, $i->currency), 'badge' => ucfirst($i->status->value), 'url' => route('payments.show', $i->trip_id)])->all()],
            [Page::Itineraries, 'Itineraries', fn () => Itinerary::query()->with(['lead:id,name', 'latestVersion'])->where(fn ($q) => $q->where('title', 'ilike', $like)->orWhere('ref', 'ilike', $like))->latest('id')->limit(self::EACH)->get()
                ->filter(fn (Itinerary $i) => $i->latestVersion !== null)
                ->map(fn (Itinerary $i) => ['title' => $i->title, 'text' => trim("{$i->ref}, {$i->lead?->name}", ', '), 'badge' => "Version {$i->latestVersion->number}", 'url' => route('itineraries.show', $i->latestVersion)])->values()->all()],
            [Page::Marketing, 'Campaigns', fn () => Campaign::query()->where('name', 'ilike', $like)->latest('id')->limit(self::EACH)->get()
                ->map(fn (Campaign $c) => ['title' => $c->name, 'text' => ucfirst($c->platform), 'badge' => ucfirst($c->status), 'url' => route('marketing.show', $c)])->all()],
        ];
    }
}
