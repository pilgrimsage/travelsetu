<?php

namespace App\Http\Controllers\App;

use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Models\Automation;
use App\Services\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Switches a rule on or off, or changes the numbers in it. */
class AutomationController extends Controller
{
    public function __invoke(Request $request, Automation $automation): RedirectResponse
    {
        // From the Marketing page a person may only touch the advertising rules.
        abort_if($automation->is_own || ($request->routeIs('marketing.*') && $automation->area !== 'marketing'), 404);

        if (! $automation->isInPlan()) {
            throw new UserFacing('This rule is not part of your plan. You can change your plan in Settings, Plan.');
        }

        $data = $request->validate([
            'enabled' => ['sometimes', 'boolean'],
            'config' => ['sometimes', 'array:'.implode(',', array_keys($automation->config))],
            'config.*' => ['required', 'numeric', 'between:1,99999999'],
        ], ['config.*.required' => 'Type a number.', 'config.*.between' => 'Type a number above zero.']);

        $automation->update([
            'enabled' => $data['enabled'] ?? $automation->enabled,
            'config' => array_map(fn ($value) => $value + 0, $data['config'] ?? []) + $automation->config,
        ]);
        Activity::log('automation.changed', ($automation->enabled ? 'On: ' : 'Off: ').$automation->words('when').'. '.$automation->words('then').'.', $automation);

        return $this->done($automation->wasChanged('enabled') ? ($automation->enabled ? 'Switched on.' : 'Switched off.') : 'Saved.');
    }
}
