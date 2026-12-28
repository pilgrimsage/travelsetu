<?php

namespace Tests\Feature\Tenancy;

use App\Models\Agency;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use App\Support\Tenancy\MySqlTenancy;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use LogicException;
use Tests\TestCase;

/** One agency must never see or change what belongs to another. */
class IsolationTest extends TestCase
{
    private Agency $theirs;

    private Lead $theirLead;

    private Agency $ours;

    protected function setUp(): void
    {
        parent::setUp();
        $this->theirs = $this->agency();
        $this->theirLead = $this->lead(['name' => 'Their Traveller']);
        $this->ours = $this->agency();
        $this->lead(['name' => 'Our Traveller']);
    }

    public function test_every_table_with_an_agency_is_protected(): void
    {
        // RefreshDatabase needs a schema owner. That login is unsafe for the web app.
        $this->assertSame([], MySqlTenancy::unprotected());
        $this->artisan('tenancy:check')->expectsOutput('Use a separate runtime login without access to the underlying tenant tables.')->assertFailed();
    }

    public function test_setup_choices_are_private_to_the_user_and_reversible(): void
    {
        $owner = $this->owner();
        $member = $this->member();
        $this->actingAs($owner);
        $url = route('preferences.update');
        $this->patch($url, ['setup_skipped' => ['ai', 'ads']])->assertSessionHasNoErrors();
        $this->assertSame(['ai', 'ads'], $owner->fresh()->preferences['setup_skipped']);
        $this->assertArrayNotHasKey('setup_skipped', $member->fresh()->preferences ?? []);
        $this->inside($this->theirs, fn () => $this->assertArrayNotHasKey('setup_skipped', $this->owner()->preferences ?? []));
        $this->patch($url, ['setup_skipped' => ['unknown']])->assertSessionHasErrors('setup_skipped.0');
        $this->patch($url, ['setup_skipped' => []])->assertSessionHasNoErrors();
        $this->assertSame([], $owner->fresh()->preferences['setup_skipped']);
    }

    public function test_models_only_return_the_current_agency(): void
    {
        $this->assertSame(['Our Traveller'], Lead::query()->pluck('name')->all());
        $this->assertNull(Lead::query()->find($this->theirLead->id));
        $this->assertSame([$this->ours->id], User::query()->pluck('agency_id')->unique()->values()->all());
    }

    public function test_an_owner_loaded_in_a_previous_context_cannot_be_edited_or_deleted(): void
    {
        $owner = $this->inside($this->theirs, fn () => $this->owner());
        $name = $owner->name;
        foreach (['saveQuietly', 'deleteQuietly'] as $operation) {
            $owner->name = 'Wrong agency';
            try {
                $owner->{$operation}();
                $this->fail('The previous agency must not be writable.');
            } catch (LogicException $e) {
                $this->assertSame('This record belongs to a different agency.', $e->getMessage());
            }
        }

        $this->inside($this->theirs, fn () => $this->assertSame($name, $this->owner()->name));
    }

    public function test_a_partial_user_model_still_checks_ownership_in_sql(): void
    {
        $other = $this->inside($this->theirs, fn () => User::query()->select('id', 'name')->findOrFail($this->theirs->owner_id));
        $name = $other->name;
        $other->name = 'Wrong agency';
        $other->saveQuietly();
        $this->inside($this->theirs, fn () => $this->assertSame($name, $this->owner()->name));
    }

    public function test_a_missing_context_rejects_an_existing_tenant_model_write(): void
    {
        $customer = Customer::query()->firstOrFail();
        $this->tenancy()->forget();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Select an agency before changing a record.');
        $customer->deleteQuietly();
    }

    public function test_a_missing_context_does_not_prevent_sign_in_or_explicit_system_work(): void
    {
        $owner = $this->owner();
        $this->tenancy()->forget();
        $this->assertTrue(User::query()->where('email', $owner->email)->exists());
        $this->assertSame(0, Lead::query()->count());
        $this->assertSame(2, $this->tenancy()->system(fn () => Lead::query()->count()));
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_plain_sql_is_held_back_by_the_database(): void
    {
        $this->assertSame(['Our Traveller'], DB::table('leads')->pluck('name')->all());
        $this->assertSame(0, DB::update('update leads set name = ? where id = ?', ['Changed', $this->theirLead->id]));
        $this->assertSame(0, DB::delete('delete from customers where agency_id = ?', [$this->theirs->id]));

        $this->inside($this->theirs, fn () => $this->assertSame('Their Traveller', DB::table('leads')->value('name')));
    }

    public function test_the_database_refuses_rows_for_another_agency(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('CHECK OPTION');

        DB::table('customers')->insert(['agency_id' => $this->theirs->id, 'name' => 'Slipped in', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_record_cannot_be_moved_to_another_agency(): void
    {
        $customer = Customer::query()->firstOrFail();
        $customer->agency_id = $this->theirs->id;

        $this->expectException(LogicException::class);
        $customer->save();
    }

    public function test_without_an_agency_every_table_looks_empty(): void
    {
        $this->tenancy()->forget();

        $this->assertSame(0, Lead::query()->count());
        $this->assertSame(0, DB::table('leads')->count());
        $this->assertSame(0, DB::table('customers')->count());
    }

    public function test_platform_work_sees_all_agencies_and_then_steps_back(): void
    {
        $this->assertSame(2, $this->tenancy()->system(fn () => Lead::query()->count()));
        $this->assertSame(1, Lead::query()->count());
    }

    public function test_an_error_inside_another_agency_brings_the_old_one_back(): void
    {
        try {
            $this->inside($this->theirs, fn () => throw new LogicException('Stop'));
        } catch (LogicException) {
        }

        $this->assertSame($this->ours->id, agency()->id);
        $this->assertSame(['Our Traveller'], DB::table('leads')->pluck('name')->all());
    }

    public function test_a_link_to_another_agencys_record_is_not_found(): void
    {
        $this->actingAs($this->owner());

        $this->get(route('leads.show', $this->theirLead->id))->assertNotFound();
        $this->patch(route('leads.update', $this->theirLead->id), ['name' => 'Changed'])->assertNotFound();
        $this->delete(route('leads.destroy', $this->theirLead->id))->assertNotFound();
        $this->inside($this->theirs, fn () => $this->assertSame('Their Traveller', $this->theirLead->fresh()->name));
    }

    public function test_ids_of_another_agency_are_refused_in_forms(): void
    {
        $theirOwner = $this->inside($this->theirs, fn () => $this->owner());
        $lead = Lead::query()->firstOrFail();

        $this->actingAs($this->owner())->post(route('leads.transfer', $lead->id), ['user_id' => $theirOwner->id, 'reason' => 'Holiday'])->assertSessionHasErrors('user_id');
        $this->post(route('tasks.store'), ['title' => 'Call them', 'due_at' => '2027-02-11T10:00', 'lead_id' => $this->theirLead->id])->assertSessionHasErrors('lead_id');

        $this->assertNotSame($theirOwner->id, $lead->fresh()->assigned_to);
    }

    public function test_the_search_box_never_finds_another_agency(): void
    {
        $this->actingAs($this->owner())->getJson(route('search', ['q' => 'Traveller']))
            ->assertOk()->assertSee('Our Traveller')->assertDontSee('Their Traveller');
    }

    public function test_a_signed_file_link_works_for_its_own_agency_only(): void
    {
        $paper = URL::temporarySignedRoute('public.paper', now()->addDay(), ['agency' => $this->ours->id, 'paper' => 999999]);

        $this->get($paper)->assertNotFound();
        $this->get(str_replace("papers/{$this->ours->id}/", "papers/{$this->theirs->id}/", $paper))->assertForbidden();
    }

    public function test_work_on_the_queue_runs_for_the_agency_that_asked(): void
    {
        config(['queue.default' => 'database']);
        $this->inside($this->theirs, fn () => NoteOnLeads::dispatch());
        $this->assertNull(DB::table('leads')->value('notes'));

        $this->tenancy()->forget();
        $this->artisan('queue:work', ['--once' => true, '--queue' => 'default'])->assertSuccessful();

        $this->inside($this->ours, fn () => $this->assertNull(DB::table('leads')->value('notes')));
        $this->inside($this->theirs, fn () => $this->assertSame('Seen by the worker', DB::table('leads')->value('notes')));
    }
}

class NoteOnLeads implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        DB::table('leads')->update(['notes' => 'Seen by the worker']);
    }
}
