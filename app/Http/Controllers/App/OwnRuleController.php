<?php

namespace App\Http\Controllers\App;

use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Http\Requests\OwnRuleRequest;
use App\Models\Automation;
use App\Models\User;
use App\Services\Activity;
use App\Services\Automation\OwnRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The agency's own rules. They are listed in Settings and on the Marketing
 * page, so the rights are checked here and not by the page.
 */
class OwnRuleController extends Controller
{
    private const MOST = 50;

    public function __construct(private readonly OwnRules $rules) {}

    public function store(OwnRuleRequest $request): RedirectResponse
    {
        $this->mustBeAllowed($request->user(), $request->config()['about']);
        if (Automation::query()->where('is_own', true)->count() >= self::MOST) {
            throw new UserFacing('You have '.self::MOST.' rules of your own, which is the most. Remove one first.');
        }
        $rule = $this->rules->save(new Automation, $request->config(), $request->user());
        $this->log('made', $rule, $request->user());

        return $this->done('The rule is on.');
    }

    public function update(OwnRuleRequest $request, Automation $automation): RedirectResponse
    {
        $this->mustBeOwn($automation, $request->user());
        $this->mustBeAllowed($request->user(), $request->config()['about']);
        $this->rules->save($automation, $request->config(), $request->user());
        $this->log('changed', $automation, $request->user());

        return $this->done('Saved.');
    }

    public function flip(Request $request, Automation $automation): RedirectResponse
    {
        $this->mustBeOwn($automation, $request->user());
        $automation->update($request->validate(['enabled' => ['required', 'boolean']]));
        $this->log($automation->enabled ? 'switched on' : 'switched off', $automation, $request->user());

        return $this->done($automation->enabled ? 'Switched on.' : 'Switched off.');
    }

    public function destroy(Request $request, Automation $automation): RedirectResponse
    {
        $this->mustBeOwn($automation, $request->user());
        $this->log('removed', $automation, $request->user());
        $automation->delete();

        return $this->done('The rule is gone.');
    }

    private function mustBeOwn(Automation $rule, User $user): void
    {
        abort_unless($rule->is_own, 404);
        $this->mustBeAllowed($user, $rule->config['about']);
    }

    private function mustBeAllowed(User $user, string $about): void
    {
        abort_unless($this->rules->mayChange($user, $about), 403);
    }

    private function log(string $what, Automation $rule, User $by): void
    {
        Activity::log('automation.own', "{$by->name} {$what} a rule. When: {$rule->words('when')}. Then: {$rule->words('then')}.", $rule);
    }
}
