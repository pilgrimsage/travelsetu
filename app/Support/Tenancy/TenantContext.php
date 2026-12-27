<?php

namespace App\Support\Tenancy;

use App\Models\Agency;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Holds the agency the current request, job or command works for, and tells
 * the database about it. MySQL views use @ts_agency and @ts_system.
 *
 * Two PostgreSQL session settings drive the row-level security policies:
 *   app.agency_id   the only agency whose rows may be read or written
 *   app.bypass_rls  "on" for platform work that spans agencies
 *
 * With neither set, every tenant table looks empty. Forgetting to set the
 * agency therefore shows nothing instead of someone else's data.
 */
final class TenantContext
{
    private ?Agency $agency = null;

    private bool $system = false;

    /** @var array<int, array{0: ?Agency, 1: bool}> */
    private array $stack = [];

    public function agency(): ?Agency
    {
        return $this->agency;
    }

    public function id(): ?int
    {
        return $this->agency?->id;
    }

    public function agencyOrFail(): Agency
    {
        return $this->agency ?? throw new RuntimeException('No agency is set for this request or job.');
    }

    public function isSystem(): bool
    {
        return $this->system;
    }

    /** Use this agency until something else is set. Web requests do this once. */
    public function set(Agency $agency): void
    {
        $this->agency = $agency;
        $this->system = false;
        $this->apply();
    }

    public function forget(): void
    {
        $this->agency = null;
        $this->system = false;
        $this->stack = [];
        $this->apply();
    }

    /** Run a callback as one agency, then go back to what was set before. */
    public function run(Agency|int $agency, Closure $callback): mixed
    {
        $agency = $agency instanceof Agency ? $agency : Agency::query()->findOrFail($agency);

        return $this->within($agency, false, $callback);
    }

    /**
     * Run a callback that may see every agency. Only for platform work: login,
     * incoming webhooks, public links, schedules and the admin area.
     */
    public function system(Closure $callback): mixed
    {
        return $this->within(null, true, $callback);
    }

    public function push(?Agency $agency, bool $system = false): void
    {
        $this->stack[] = [$this->agency, $this->system];
        $this->agency = $agency;
        $this->system = $system;
        $this->apply();
    }

    public function pop(): void
    {
        [$this->agency, $this->system] = array_pop($this->stack) ?? [null, false];
        $this->apply();
    }

    /** Send the current values to the database. Also called after a reconnect. */
    public function apply(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement('set @ts_agency = ?, @ts_system = ?', [$this->id(), (int) $this->system]);

            return;
        }

        DB::select("select set_config('app.agency_id', ?, false), set_config('app.bypass_rls', ?, false)", [
            (string) ($this->agency?->id ?? ''),
            $this->system ? 'on' : 'off',
        ]);
    }

    private function within(?Agency $agency, bool $system, Closure $callback): mixed
    {
        $this->push($agency, $system);

        try {
            $result = $callback($agency);
            if ($result instanceof PendingDispatch) {
                // Laravel queues the job when this object is let go. That has to
                // happen here, or the job would run without its agency.
                $result = null;
            }
        } catch (Throwable $e) {
            try {
                $this->pop();
            } catch (QueryException) {
                // PostgreSQL takes no commands in a failed transaction. Its rollback
                // brings the old settings back, and the first error is the one to show.
            }
            throw $e;
        }
        $this->pop();

        return $result;
    }
}
