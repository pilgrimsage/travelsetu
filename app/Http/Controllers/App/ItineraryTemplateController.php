<?php

namespace App\Http\Controllers\App;

use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Http\Requests\ItineraryRequest;
use App\Models\ItineraryTemplate;
use App\Services\Activity;
use App\Services\Itineraries\ItineraryBuilder;
use App\Services\Itineraries\ItineraryDocument;
use App\Services\Itineraries\ItineraryExporter;
use App\Services\Itineraries\ItineraryPricing;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as FileResponse;

/** The agency's library: shared master plans and saved copies of them. */
class ItineraryTemplateController extends Controller
{
    public function __construct(private readonly ItineraryBuilder $builder) {}

    public function edit(Request $request, ItineraryTemplate $template, ItineraryPricing $pricing): Response
    {
        $template->load(['lead:id,name', 'customer:id,name', 'source:id,name']);

        return Inertia::render('itineraries/Template', [
            'template' => $template->only('id', 'name', 'nickname', 'kind', 'category', 'destination', 'nights', 'hotel_category', 'design', 'content', 'is_admin_only', 'is_favourite', 'updated_at')
                + ['for' => $template->lead?->name ?? $template->customer?->name, 'source' => $template->source?->name],
            'mayEdit' => $template->kind === 'copy' || ItineraryController::mayEditMaster($request->user()),
            'lengths' => fn () => $template->kind === 'copy' ? [] : ItineraryTemplate::query()->masters()->orderBy('nights')->get(['id', 'name', 'nights'])
                ->filter(fn (ItineraryTemplate $t) => ItineraryController::family($t->name) === ItineraryController::family($template->name))
                ->map(fn (ItineraryTemplate $t) => ['id' => $t->id, 'nights' => $t->nights, 'label' => $t->durationLabel()])->values(),
            'price' => fn () => $pricing->bestFor($template->destination, $template->nights, $template->hotel_category)?->only('name', 'price', 'currency'),
            'photos' => Inertia::optional(fn () => ItineraryController::library()),
            'desk' => fn () => ItineraryController::desk($template->destination),
        ]);
    }

    /** A new master, from nothing or from another plan. */
    public function store(Request $request): RedirectResponse
    {
        $this->builder->mustBeAllowedToEditMaster($request->user());
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'], 'destination' => ['required', 'string', 'max:120'], 'nights' => ['required', 'integer', 'between:0,44'],
            'hotel_category' => ['nullable', 'string', 'max:40'], 'from_id' => ['nullable', 'integer', 'exists:itinerary_templates,id'],
        ]);
        $this->builder->mustHaveRoom();

        $from = isset($data['from_id']) ? ItineraryTemplate::query()->findOrFail($data['from_id']) : ItineraryTemplate::query()->masters()->where('is_admin_only', true)->first();
        $content = $this->resize(['title' => $data['name']] + ($from?->content ?? []), $data['nights']);
        if (! isset($data['from_id'])) {
            // Keep the agency's own wording for what is included and the notes, but not another place's days.
            $content = ['title' => $data['name'], 'route' => $data['destination'], 'days' => $this->emptyDays($data['nights']), 'hotels' => [], 'cover' => null] + $content;
            unset($content['trip']);
        }

        $template = ItineraryTemplate::query()->create([
            'name' => $data['name'], 'destination' => $data['destination'], 'nights' => $data['nights'], 'hotel_category' => $data['hotel_category'] ?? $from?->hotel_category,
            'design' => $from->design ?? agency()->setting('itinerary.default_design'), 'content' => $content, 'created_by' => $request->user()->id,
        ]);
        Activity::log('itinerary.master_added', "{$request->user()->name} added the master plan {$template->name}.", $template);

        return redirect()->route('itineraries.templates.edit', ['template' => $template, 'edit' => 1])->with('success', 'The master is ready. Fill in the days.');
    }

    public function update(ItineraryRequest $request, ItineraryTemplate $template): RedirectResponse
    {
        if ($template->kind === 'master') {
            $this->builder->mustBeAllowedToEditMaster($request->user());
        }
        $content = $request->content();
        $template->update($request->safe()->only(['name', 'destination', 'hotel_category', 'category', 'nickname', 'design']) + ['content' => $content, 'nights' => max(0, count($content['days']) - 1)]);
        ItineraryController::rememberCategory($template->category);
        $template->kind === 'master' && Activity::log('itinerary.master_changed', "{$request->user()->name} changed the master plan {$template->name}.", $template);

        return $this->done($template->kind === 'master' ? 'The master is saved. Itineraries already made from it did not change.' : 'Saved.');
    }

    /** The same plan again, in another length when one is given. */
    public function duplicate(Request $request, ItineraryTemplate $template): RedirectResponse
    {
        $template->kind === 'master' && $this->builder->mustBeAllowedToEditMaster($request->user());
        $data = $request->validate(['nights' => ['nullable', 'integer', 'between:0,44']]);
        $this->builder->mustHaveRoom();

        $nights = $data['nights'] ?? $template->nights;
        $copy = $template->replicate()->fill(['nights' => $nights, 'content' => $this->resize($template->content, $nights), 'created_by' => $request->user()->id, 'is_favourite' => false, 'is_ready_made' => false]);
        if ($template->kind === 'master' && isset($data['nights'])) {
            $copy->name = ItineraryController::family($template->name)." {$nights}N/".($nights + 1).'D';
            if (ItineraryTemplate::query()->masters()->where('name', $copy->name)->exists()) {
                throw new UserFacing("There is already a plan for {$nights} nights.");
            }
        } else {
            $copy->name = $template->kind === 'master' ? "{$template->name} (copy)" : $template->name;
            $copy->nickname = $template->nickname ? "{$template->nickname} (copy)" : null;
        }
        $copy->save();

        return redirect()->route('itineraries.templates.edit', ['template' => $copy, 'edit' => 1])->with('success', 'Copied. Change what is different.');
    }

    public function favourite(ItineraryTemplate $template): RedirectResponse
    {
        $template->update(['is_favourite' => ! $template->is_favourite]);

        return $this->done();
    }

    public function destroy(Request $request, ItineraryTemplate $template): RedirectResponse
    {
        $template->kind === 'master' && $this->builder->mustBeAllowedToEditMaster($request->user());
        if ($template->is_admin_only) {
            throw new UserFacing('This is the base plan for new masters. It can’t be removed.');
        }
        $template->delete();

        return redirect()->route('itineraries.index', ['tab' => $template->kind === 'master' ? 'masters' : 'copies'], 303)->with('success', 'Removed. Itineraries made from it are still there.');
    }

    public function download(ItineraryTemplate $template, string $format, ItineraryDocument $document, ItineraryExporter $exporter): FileResponse
    {
        return $exporter->download($document->fromTemplate($template), $format, inline: false);
    }

    /** Make a plan longer or shorter. The last day, the way home, stays last. */
    private function resize(array $content, int $nights): array
    {
        $days = array_values($content['days'] ?? []);
        $last = array_pop($days);
        $days = array_slice($days, 0, $nights);
        while (count($days) < $nights) {
            $days[] = ['title' => 'Free day', 'drive' => '', 'lines' => ['A day at leisure. Write the plan here.']];
        }

        return ['days' => [...$days, $last ?? $this->emptyDays(0)[0]]] + $content;
    }

    private function emptyDays(int $nights): array
    {
        return array_map(fn (int $i) => [
            'title' => $i === 0 ? 'Arrive at {{PICKUP}}' : ($i === $nights ? 'Drop at {{DROP}}' : 'Day '.($i + 1)), 'drive' => '', 'lines' => ['Morning: '],
        ], range(0, max(0, $nights)));
    }
}
