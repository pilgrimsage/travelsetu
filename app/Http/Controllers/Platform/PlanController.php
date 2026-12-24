<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The plans agencies can choose. A plan is never deleted, only taken off sale. */
class PlanController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('platform/Plans', [
            'plans' => fn () => Plan::query()->withCount('agencies')->orderBy('sort')->orderBy('id')->get(),
            'features' => config('travelsetu.features'), 'limits' => config('travelsetu.limits'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->check($request);
        $code = $base = Str::slug($data['name']) ?: 'plan';
        for ($i = 2; Plan::query()->where('code', $code)->exists(); $i++) {
            $code = "{$base}-{$i}";
        }
        Plan::query()->create($data + ['code' => $code, 'sort' => (int) Plan::query()->max('sort') + 1]);

        return $this->done("{$data['name']} is saved.");
    }

    /** Prices count from each agency's next bill. Features and limits count at once. */
    public function update(Request $request, Plan $plan): RedirectResponse
    {
        $plan->update($this->check($request, $plan));

        return $this->done("{$plan->name} is saved.");
    }

    private function check(Request $request, ?Plan $plan = null): array
    {
        $limits = array_keys(config('travelsetu.limits'));
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('plans')->ignore($plan)], 'tagline' => ['nullable', 'string', 'max:160'],
            'price_monthly' => ['required', 'numeric', 'min:0', 'max:9999999'], 'price_yearly' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'highlights' => ['present', 'array', 'max:10'], 'highlights.*' => ['required', 'string', 'max:80'],
            'features' => ['present', 'array'], 'features.*' => [Rule::in(array_keys(config('travelsetu.features')))],
            'limits' => ['present', 'array:'.implode(',', $limits)], 'limits.*' => ['nullable', 'integer', 'min:1', 'max:10000000'], 'is_public' => ['required', 'boolean'],
        ], ['name.unique' => 'Another plan already has this name.', 'limits.*.min' => 'Leave it empty for no limit.']);
        $data['limits'] = array_map(fn ($value) => $value === null ? null : (int) $value, $data['limits'] + array_fill_keys($limits, null));

        return $data;
    }
}
