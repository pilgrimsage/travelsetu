<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\PriceItem;
use App\Models\User;
use App\Services\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The price list. It is the only place AI takes prices from, so a price typed
 * by someone who may not approve waits as a draft.
 */
class PriceController extends Controller
{
    public const CATEGORIES = ['package', 'hotel', 'transfer', 'activity', 'flight', 'visa', 'other'];

    public function store(Request $request): RedirectResponse
    {
        $item = PriceItem::query()->create($this->validated($request) + $this->approval($request->user()));
        Activity::log('price.added', "{$request->user()->name} added the price {$item->name}, ".agency()->money($item->price).'.', $item);

        return $this->done($item->status === 'approved' ? 'Added. AI can quote it from now on.' : 'Added as a draft. Someone with checker rights approves it.');
    }

    public function update(Request $request, PriceItem $item): RedirectResponse
    {
        $was = $item->price;
        $item->update($this->validated($request) + $this->approval($request->user()));
        if ($item->price !== $was) {
            Activity::log('price.changed', "{$request->user()->name} changed {$item->name} from ".agency()->money($was).' to '.agency()->money($item->price).'.', $item);
        }

        return $this->done($item->status === 'approved' ? 'Saved. New replies use this price.' : 'Saved as a draft. Someone with checker rights approves it.');
    }

    public function approve(Request $request, PriceItem $item): RedirectResponse
    {
        $item->update($this->approval($request->user()));
        Activity::log('price.approved', "{$request->user()->name} approved the price {$item->name}.", $item);

        return $this->done('Approved. AI can quote it from now on.');
    }

    public function destroy(Request $request, PriceItem $item): RedirectResponse
    {
        $item->delete();
        Activity::log('price.removed', "{$request->user()->name} removed the price {$item->name}.", $item);

        return $this->done('Removed. Trips already quoted keep their price.');
    }

    private function approval(User $user): array
    {
        return $user->canOpen('settings', 3)
            ? ['status' => 'approved', 'approved_by' => $user->id, 'approved_at' => now()]
            : ['status' => 'draft', 'approved_by' => null, 'approved_at' => null];
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'], 'category' => ['required', Rule::in(self::CATEGORIES)], 'destination' => ['nullable', 'string', 'max:120'],
            'nights' => ['nullable', 'integer', 'between:1,60'], 'hotel_category' => ['nullable', 'string', 'max:40'], 'season' => ['nullable', 'string', 'max:80'],
            'valid_from' => ['nullable', 'date'], 'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'], 'unit' => ['required', Rule::in(['person', 'night', 'vehicle', 'group'])],
            'price' => ['required', 'numeric', 'between:0,999999999'], 'supplier_cost' => ['nullable', 'numeric', 'between:0,999999999'], 'notes' => ['nullable', 'string', 'max:500'],
        ], ['name.required' => 'Name the item.', 'price.required' => 'Type a price.', 'valid_to.after_or_equal' => 'The last day is before the first day.']);
    }
}
