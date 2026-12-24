<?php

namespace App\Services\Automation;

use App\Models\Automation;
use App\Models\AutomationRun;
use Illuminate\Database\Eloquent\Model;

/**
 * Reads the switches in Settings, Automations and keeps count of what ran.
 */
class Automations
{
    public function find(string $key): ?Automation
    {
        return Automation::query()->where('key', $key)->first();
    }

    public function isOn(string $key): bool
    {
        return (bool) $this->find($key)?->runs();
    }

    public function config(string $key, string $setting, mixed $default = null): mixed
    {
        return $this->find($key)?->config[$setting] ?? $default;
    }

    /**
     * Do the work once for each subject and dedupe key. Returns false when the
     * automation is off or has already run for this.
     */
    public function once(string $key, string $dedupeKey, callable $work, ?Model $subject = null): bool
    {
        $automation = $this->find($key);

        if (! $automation?->runs()) {
            return false;
        }

        // The unique index decides who runs, so overlapping schedules are safe.
        $claimed = AutomationRun::query()->insertOrIgnore([
            'agency_id' => agency()->id,
            'automation_id' => $automation->id,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'dedupe_key' => $dedupeKey,
            'outcome' => 'running',
            'created_at' => now(),
        ]);

        if ($claimed === 0) {
            return false;
        }

        $run = AutomationRun::query()->where('automation_id', $automation->id)->where('dedupe_key', $dedupeKey)->firstOrFail();

        try {
            $detail = $work($automation);
            $run->update(['outcome' => $detail === false ? 'skipped' : 'done', 'detail' => is_string($detail) ? mb_substr($detail, 0, 500) : null]);
        } catch (\Throwable $e) {
            // Let the next schedule try again.
            $run->delete();
            throw $e;
        }

        if ($detail !== false) {
            $automation->increment('runs', 1, ['last_run_at' => now()]);
        }

        return $detail !== false;
    }

    /** Write down that a rule could not do its work. True the first time, so people hear it once and not at every try. */
    public function failed(string $key, string $dedupeKey, string $why, Model $subject): bool
    {
        return AutomationRun::query()->insertOrIgnore([
            'agency_id' => agency()->id, 'automation_id' => $this->find($key)->id, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(),
            'dedupe_key' => $dedupeKey, 'outcome' => 'failed', 'detail' => mb_substr($why, 0, 500), 'created_at' => now(),
        ]) === 1;
    }

    /** What failed() wrote down, or null when all went well. */
    public function whyFailed(string $key, string $dedupeKey): ?string
    {
        return AutomationRun::query()->where('automation_id', $this->find($key)?->id)->where('dedupe_key', $dedupeKey)->where('outcome', 'failed')->value('detail');
    }

    public function count(string $key): void
    {
        $this->find($key)?->increment('runs', 1, ['last_run_at' => now()]);
    }
}
