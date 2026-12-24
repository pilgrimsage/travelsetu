<?php

namespace Tests\Feature\Accounts;

use App\Models\Agency;
use App\Models\Integration;
use App\Models\Invitation;
use App\Models\Role;
use App\Models\TermsVersion;
use App\Models\User;
use App\Services\Team\TeamDesk;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Sign up, sign in, invitations and passwords. */
class SignInTest extends TestCase
{
    private const FORM = ['agency_name' => 'Hill Trails', 'name' => 'Asha Rao', 'email' => 'asha@example.com', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password', 'terms' => true];

    public function test_signing_up_makes_an_agency_that_is_ready_to_work(): void
    {
        Notification::fake();
        $this->post(route('register.store'), self::FORM)->assertRedirect();

        $agency = Agency::query()->sole();
        $this->enter($agency);
        $owner = $this->owner();
        $this->assertSame(['Hill Trails', 'trial', 'hill-trails'], [$agency->name, $agency->status, $agency->slug]);
        $this->assertSame('2027-02-24', $agency->trial_ends_at->timezone($agency->timezone)->toDateString());
        $this->assertTrue($owner->isOwner());
        $this->assertSame(count(config('travelsetu.roles')), Role::query()->count());
        $this->assertSame(count(config('travelsetu.integrations')), Integration::query()->count());
        $this->assertSame(1, TermsVersion::query()->count());
        Notification::assertSentTo($owner, VerifyEmail::class);
        $this->assertAuthenticatedAs($owner);
    }

    #[TestWith(['Asia/Calcutta', 'Asia/Kolkata'])]
    #[TestWith(['Asia/Katmandu', 'Asia/Kathmandu'])]
    #[TestWith(['Asia/Dubai', 'Asia/Dubai'])]
    #[TestWith(['Somewhere/Else', 'Asia/Kolkata'])]
    public function test_any_browser_can_sign_up_whatever_it_calls_its_time_zone(string $browser, string $kept): void
    {
        $this->post(route('register.store'), ['timezone' => $browser] + self::FORM)->assertSessionHasNoErrors();
        $this->assertSame($kept, Agency::query()->sole()->timezone);
    }

    public function test_sign_up_needs_a_new_email_a_good_password_and_the_terms(): void
    {
        $this->post(route('register.store'), self::FORM);
        auth()->logout();
        $this->post(route('register.store'), self::FORM)->assertSessionHasErrors('email');
        $this->post(route('register.store'), ['email' => 'new@example.com', 'password' => 'short', 'password_confirmation' => 'short'] + self::FORM)->assertSessionHasErrors('password');
        $this->post(route('register.store'), ['email' => 'new@example.com', 'terms' => false] + self::FORM)->assertSessionHasErrors('terms');
        $this->assertSame(1, Agency::query()->count());
    }

    /** The owner of a new agency who has not opened the link in our email yet. */
    private function newcomer(): User
    {
        $this->agency();
        $owner = $this->owner();
        $owner->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($owner);

        return $owner;
    }

    public function test_someone_who_mistyped_their_address_can_put_it_right(): void
    {
        Notification::fake();
        $owner = $this->newcomer();
        $this->get(route('verification.notice'))->assertInertia(fn (AssertableInertia $page) => $page->where('email', $owner->email));

        $this->put(route('verification.address'), ['email' => 'right@example.com', 'password' => 'wrong'])->assertSessionHasErrors('password');
        $this->put(route('verification.address'), ['email' => $this->member()->email, 'password' => 'password'])->assertSessionHasErrors('email');
        Notification::assertNothingSent();

        $this->put(route('verification.address'), ['email' => ' Right@Example.com', 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame(['right@example.com', null], [$owner->fresh()->email, $owner->fresh()->email_verified_at]);
        Notification::assertSentTo($owner, VerifyEmail::class);

        $owner->fresh()->markEmailAsVerified();
        $this->actingAs($owner->fresh())->put(route('verification.address'), ['email' => 'other@example.com', 'password' => 'password'])->assertNotFound();
    }

    public function test_an_install_can_do_without_the_confirming_link(): void
    {
        config(['travelsetu.verify_email' => false]);
        Notification::fake();
        $this->post(route('register.store'), self::FORM);
        $this->get(route('leads.index'))->assertOk();
        Notification::assertNothingSent();
    }

    public function test_the_app_waits_until_the_email_is_confirmed(): void
    {
        $owner = $this->newcomer();
        $this->get(route('leads.index'))->assertRedirect(route('verification.notice'));

        $this->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $owner->id, 'hash' => sha1($owner->email)]));
        $this->assertNotNull($owner->fresh()->email_verified_at);
        $this->actingAs($this->owner())->get(route('leads.index'))->assertOk();
    }

    public function test_only_people_who_still_work_there_can_sign_in(): void
    {
        $this->agency();
        $member = $this->member();
        $this->tenancy()->forget();
        $this->post(route('login.store'), ['email' => $member->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post(route('login.store'), ['email' => mb_strtoupper($member->email), 'password' => 'password'])->assertRedirect(route('home'));
        $this->assertAuthenticatedAs($member);

        auth()->logout();
        DB::table('users')->where('id', $member->id)->update(['is_active' => false]);
        $this->post(route('login.store'), ['email' => $member->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_guessing_a_password_is_slowed_down(): void
    {
        $this->agency();
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), ['email' => $this->owner()->email, 'password' => 'wrong']);
        }
        $this->post(route('login.store'), ['email' => $this->owner()->email, 'password' => 'password'])->assertTooManyRequests();
        $this->assertGuest();
    }

    public function test_an_invitation_works_once_and_only_while_it_is_fresh(): void
    {
        Mail::fake();
        $this->agency();
        $data = ['name' => 'Ravi', 'email' => 'ravi@example.com', 'role_id' => Role::query()->where('key', 'sales_agent')->value('id')];
        $link = app(TeamDesk::class)->invite($data, $this->owner());
        $token = basename($link);
        $this->assertStringNotContainsString($token, json_encode(Invitation::query()->get()->makeVisible('token_hash')), 'Only a hash is kept.');
        $agency = agency();
        $this->tenancy()->forget();

        $join = ['name' => 'Ravi Sen', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'];
        $this->get($link)->assertOk()->assertInertia(fn ($page) => $page->where('invitation.agency', $agency->name));
        $this->post($link, $join)->assertRedirect(route('home'));
        $user = User::query()->withoutGlobalScopes()->where('email', 'ravi@example.com')->sole();
        $this->assertSame($agency->id, $user->agency_id);
        $this->assertTrue(Hash::check('a-long-password', $user->password));

        auth()->logout();
        $this->tenancy()->forget();
        $this->post($link, $join)->assertSessionHas('error');

        $this->enter($agency);
        $late = app(TeamDesk::class)->invite(['email' => 'late@example.com'] + $data, $this->owner());
        $this->travel(8)->days();
        $this->tenancy()->forget();
        $this->get($late)->assertInertia(fn ($page) => $page->where('invitation', null));
    }

    public function test_a_forgotten_password_never_tells_who_has_an_account(): void
    {
        Notification::fake();
        $this->agency();
        $owner = $this->owner();
        $this->tenancy()->forget();
        $known = $this->post(route('password.email'), ['email' => $owner->email]);
        $unknown = $this->post(route('password.email'), ['email' => 'nobody@example.com']);
        Notification::assertSentTo($owner, ResetPassword::class);
        $this->assertSame($known->getSession()->get('status'), $unknown->getSession()->get('status'));
        $unknown->assertSessionHasNoErrors();
    }

    public function test_a_new_email_address_needs_the_password_and_a_new_check(): void
    {
        Notification::fake();
        $this->agency();
        $this->actingAs($this->owner())->patch(route('account.profile'), ['name' => 'Asha Rao', 'email' => 'other@example.com'])->assertSessionHasErrors('current_password');
        $this->patch(route('account.profile'), ['name' => 'Asha Rao', 'email' => 'other@example.com', 'current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame(['other@example.com', null], [$this->owner()->email, $this->owner()->email_verified_at]);
        Notification::assertSentTo($this->owner(), VerifyEmail::class);
    }
}
