<?php

namespace App\Http\Controllers\App;

use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Http\Present;
use App\Models\Customer;
use App\Models\Referral;
use App\Models\Review;
use App\Models\Trip;
use App\Services\Activity;
use App\Services\AfterSales\Reviews;
use App\Services\Ai\WritingDesk;
use App\Services\Marketing\Audiences;
use App\Support\Download;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as FileResponse;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Reviews, referrals and the groups worth writing to again. */
class FeedbackController extends Controller
{
    public function __construct(private readonly Reviews $reviews) {}

    public function index(Request $request, Audiences $audiences): Response
    {
        $show = in_array($request->query('show'), ['reply', 'five', 'private'], true) ? $request->query('show') : 'all';

        return Inertia::render('feedback/Index', [
            'show' => $show,
            'numbers' => fn () => $this->reviews->numbers(),
            'tabCounts' => fn () => ['all' => Review::query()->submitted()->count(), 'reply' => $this->needReply()->count(), 'five' => Review::query()->submitted()->where('rating', 5)->count(), 'private' => Review::query()->submitted()->where('is_private', true)->count()],
            'spread' => fn () => Review::query()->submitted()->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating'),
            'reviews' => fn () => $this->page($show),
            'waiting' => fn () => $this->reviews->waiting()->limit(100)->get()->map(fn (Trip $trip) => ['id' => $trip->id, 'title' => $trip->title, 'ends_on' => $trip->ends_on->toDateString(), 'customer' => $trip->customer->only(['id', 'name']), 'reachable' => filled($trip->customer->phone) || filled($trip->customer->email)]),
            'groups' => fn () => $audiences->all(),
        ]);
    }

    /** Ask the picked travellers how it was. */
    public function request(Request $request): RedirectResponse
    {
        $data = $request->validate(['trip_ids' => ['required', 'array', 'min:1', 'max:100'], 'trip_ids.*' => ['integer', 'exists:trips,id']], ['trip_ids.required' => 'Pick at least one traveller.']);
        $sent = 0;
        $problems = [];
        foreach ($this->reviews->waiting(365)->whereIn('id', $data['trip_ids'])->get() as $trip) {
            try {
                $this->reviews->request($trip);
                $sent++;
            } catch (UserFacing $e) {
                $problems[] = "{$trip->customer->name}: {$e->getMessage()}";
            }
        }
        if ($sent === 0) {
            throw new UserFacing($problems[0] ?? 'These travellers were asked already.');
        }

        return $this->done(($sent === 1 ? '1 traveller was asked.' : "{$sent} travellers were asked.").($problems ? ' Not sent: '.implode(' ', $problems) : ''));
    }

    public function referral(Customer $customer): RedirectResponse
    {
        $this->reviews->askReferral($customer);

        return $this->done("{$customer->firstName()} got a link to share with friends.");
    }

    /** A fresh draft for the reply. Nothing is sent. */
    public function draft(Review $review, WritingDesk $desk): JsonResponse
    {
        if ($review->submitted_at === null || $review->reply_status === 'approved') {
            throw new UserFacing('This review does not need a reply.');
        }
        $review->update(['reply' => $desk->reviewReply($review->load(['customer', 'trip'])), 'reply_status' => 'draft']);

        return response()->json(['text' => $review->reply]);
    }

    public function reply(Request $request, Review $review): RedirectResponse
    {
        $data = $request->validate(['text' => ['required', 'string', 'max:2000']], ['text.required' => 'Write the reply first.']);
        $this->reviews->approveReply($review, $data['text'], $request->user());

        return $this->done('Your reply is on its way.');
    }

    /** The group as a file for Google Ads or Meta Ads. */
    public function audience(Request $request, Audiences $audiences): FileResponse
    {
        $data = $request->validate(['group' => ['required', Rule::in(array_keys(Audiences::GROUPS))], 'for' => ['required', Rule::in(['google', 'meta'])]]);
        $rows = $audiences->rows($data['group'], forGoogle: $data['for'] === 'google');
        Activity::log('audience.exported', 'The group "'.Audiences::GROUPS[$data['group']]['name'].'" was saved as a list for '.ucfirst($data['for']).' ads.', null, ['people' => count($rows) - 1]);

        return Download::csv($rows, "audience-{$data['group']}-{$data['for']}");
    }

    private function page(string $show): mixed
    {
        $query = ($show === 'reply' ? $this->needReply() : Review::query()->submitted())->with(['customer', 'trip', 'answeredBy'])
            ->when($show === 'five', fn ($q) => $q->where('rating', 5))->when($show === 'private', fn ($q) => $q->where('is_private', true));
        $page = $query->latest('submitted_at')->paginate(9)->withQueryString();
        $referrals = Referral::query()->whereIn('customer_id', $page->getCollection()->pluck('customer_id'))->get()->groupBy('customer_id');

        return $page->through(fn (Review $review) => Present::review($review) + [
            'customer' => $review->customer->only(['id', 'name']), 'trip' => $review->trip?->only(['id', 'title']), 'answered_by' => $review->answeredBy?->name,
            'referral' => match (true) {
                ! $referrals->has($review->customer_id) => null,
                $referrals[$review->customer_id]->contains('status', 'booked') => 'booked',
                $referrals[$review->customer_id]->contains('status', 'received') => 'received',
                default => 'asked',
            },
        ]);
    }

    private function needReply(): mixed
    {
        return Review::query()->submitted()->where('reply_status', '<>', 'approved');
    }
}
