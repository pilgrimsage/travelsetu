<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Trip;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Short lists for the boxes where a person picks a lead or a customer. */
class LookupController extends Controller
{
    public function leads(Request $request): JsonResponse
    {
        $query = Lead::query()->when($request->boolean('open'), fn ($q) => $q->whereNotIn('status', ['lost', 'won']));

        return response()->json(['items' => $this->find($query, $request, ['name', 'email', 'ref', 'destination'])->map(fn (Lead $lead) => [
            'id' => $lead->id, 'name' => $lead->name, 'text' => implode(', ', array_filter([$lead->ref, $lead->destination, $lead->travel_date?->format('j M Y'), $lead->phone])),
            'destination' => $lead->destination, 'nights' => $lead->nights, 'status' => $lead->status->value,
        ])]);
    }

    public function customers(Request $request): JsonResponse
    {
        return response()->json(['items' => $this->find(Customer::query(), $request, ['name', 'email', 'city'])->map(fn (Customer $customer) => [
            'id' => $customer->id, 'name' => $customer->name, 'text' => implode(', ', array_filter([$customer->phone, $customer->email, $customer->city])),
        ])]);
    }

    public function trips(Request $request): JsonResponse
    {
        $text = mb_substr(trim((string) $request->query('q')), 0, 80);
        $like = '%'.addcslashes($text, '%_\\').'%';
        $trips = Trip::query()->with('customer')->when($text !== '', fn ($q) => $q->where(fn ($q) => $q->where('title', 'ilike', $like)->orWhere('ref', 'ilike', $like)->orWhereHas('customer', fn ($q) => $q->where('name', 'ilike', $like))))
            ->orderByDesc('starts_on')->limit(8)->get();

        return response()->json(['items' => $trips->map(fn (Trip $trip) => ['id' => $trip->id, 'name' => $trip->customer->name, 'text' => "{$trip->title}, ".$trip->starts_on->format('j M Y')])]);
    }

    private function find(Builder $query, Request $request, array $columns): mixed
    {
        $text = mb_substr(trim((string) $request->query('q')), 0, 80);
        $like = '%'.addcslashes($text, '%_\\').'%';
        $phone = Phone::normalise($text);

        return $query->when($text !== '', fn ($q) => $q->where(function ($q) use ($columns, $like, $phone) {
            foreach ($columns as $column) {
                $q->orWhere($column, 'ilike', $like);
            }
            $phone && $q->orWhere('phone_norm', $phone);
        }))->latest('id')->limit(8)->get();
    }
}
