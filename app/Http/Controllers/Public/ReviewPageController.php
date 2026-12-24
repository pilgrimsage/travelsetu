<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Services\AfterSales\Reviews;
use App\Support\Tenancy\PublicLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** One minute of feedback after a trip. */
class ReviewPageController extends Controller
{
    public function __construct(private readonly PublicLink $links, private readonly Reviews $reviews) {}

    public function show(string $token): Response
    {
        $review = $this->links->record(Review::class, $token)->load(['trip', 'customer']);
        $isHappy = $review->submitted_at !== null && $review->rating >= 4;

        return Inertia::render('public/Review', [
            'meta' => ['title' => 'How was your trip?', 'description' => 'Tell '.agency()->name.' in one minute.'],
            'token' => $token,
            'trip' => $review->trip ? ['title' => $review->trip->title, 'destination' => $review->trip->destination, 'ends_on' => $review->trip->ends_on->toDateString()] : null,
            'name' => $review->customer?->firstName(),
            'sent' => $review->submitted_at === null ? null : ['rating' => $review->rating, 'body' => $review->body],
            // Everyone may write in public, whatever they rated: review sites forbid asking only happy travellers.
            'share' => $review->submitted_at === null ? null : [
                'public' => agency()->setting('review_link') ?: null,
                'friend' => $isHappy && $review->customer ? $this->reviews->referralLink($review->customer) : null,
                'gift' => agency()->setting('aftersales.friend_gift') ?: null,
            ],
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $review = $this->links->record(Review::class, $token);
        $data = $request->validate(['rating' => ['required', 'integer', 'between:1,5'], 'body' => ['nullable', 'string', 'max:2000'], 'would_recommend' => ['required', 'boolean']], ['rating.required' => 'Tap the stars first.', 'rating.between' => 'Tap the stars first.', 'would_recommend.required' => 'Tell us if you would recommend us.']);
        $this->reviews->submit($review, (int) $data['rating'], $data['body'] ?? null, (bool) $data['would_recommend']);

        return $this->done('Thank you for your feedback.');
    }
}
