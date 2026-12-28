<?php

namespace App\Http\Controllers\Settings;

use App\Exceptions\UserFacing;
use App\Http\Controllers\Controller;
use App\Models\AiService;
use App\Services\Activity;
use App\Services\Ai\AiRunner;
use App\Services\Ai\AiUnavailable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AiServiceController extends Controller
{
    public function __construct(private readonly AiRunner $ai) {}

    public function update(Request $request, AiService $service): RedirectResponse
    {
        $takesKey = in_array($service->key, ['chat', 'summary'], true);
        $data = $request->validate([
            'mode' => ['sometimes', Rule::in($takesKey ? ['production', 'testing', 'skip'] : ['testing', 'skip'])],
            'rate' => ['required', 'numeric', 'between:0,10000'],
            'enabled' => ['sometimes', 'boolean'],
            ...($takesKey ? [
                'vendor' => ['required', Rule::in(array_keys(AiRunner::VENDORS))],
                'model' => ['required', 'string', 'max:80', 'regex:/^[\w.:\/-]+$/'],
                'api_key' => ['nullable', 'string', 'max:400'],
                'remove_key' => ['sometimes', 'boolean'],
            ] : []),
        ], ['model.regex' => 'Type the model name exactly as the provider writes it.', 'rate.required' => 'Type what you pay.']);

        $newKey = trim((string) ($data['api_key'] ?? ''));
        $service->fill(collect($data)->only(['rate', 'enabled', 'vendor', 'model'])->all());

        $mode = $data['mode'] ?? null;
        if ($mode !== null) {
            $service->enabled = $mode !== 'skip';
        }
        if ($mode === 'production' && (($data['remove_key'] ?? false) || ($newKey === '' && blank($service->api_key)))) {
            throw new UserFacing('Add a provider key before switching to production.');
        }
        if ($mode === 'testing' && filled($service->api_key) && ! ($data['remove_key'] ?? false)) {
            throw new UserFacing('Confirm removal of the provider key before testing.');
        }
        if ((! $service->enabled || $mode === 'testing') && ($newKey !== '' || $service->isDirty(['vendor', 'model']))) {
            throw new UserFacing('Select production before changing provider details.');
        }

        if ($data['remove_key'] ?? false) {
            $service->fill(['api_key' => null, 'last_error' => null]);
        } elseif ($newKey !== '') {
            $service->api_key = $newKey;
        } elseif ($service->isDirty('vendor') && filled($service->api_key)) {
            throw new UserFacing('Paste a key from '.AiRunner::VENDORS[$service->vendor].' too. The saved key belongs to another provider.');
        }

        // A new key or model is tried first, so a typing mistake never stops the replies.
        if ($takesKey && $service->isLive() && ($newKey !== '' || $service->isDirty(['vendor', 'model', 'enabled']))) {
            $this->try($service);
            $service->fill(['checked_at' => now(), 'last_error' => null]);
        }
        $service->save();
        Activity::log('ai.changed', "{$request->user()->name} changed {$service->label}.", $service);

        return $this->done('Saved.');
    }

    public function check(AiService $service): RedirectResponse
    {
        if (! $service->enabled) {
            return $this->done('Skipped. No provider was contacted.');
        }
        if (! $service->isLive() || ! isset(AiRunner::VENDORS[$service->vendor])) {
            return $this->done('Working, without a real AI account.');
        }
        try {
            $this->try($service);
        } catch (UserFacing $e) {
            $service->update(['checked_at' => now(), 'last_error' => $e->getMessage()]);
            throw $e;
        }
        $service->update(['checked_at' => now(), 'last_error' => null]);

        return $this->done('Checked just now. It works.');
    }

    private function try(AiService $service): void
    {
        try {
            $this->ai->check($service);
        } catch (AiUnavailable $e) {
            throw new UserFacing($e->getMessage());
        }
    }
}
