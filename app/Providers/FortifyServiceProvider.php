<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Actions\Fortify\UpdateUserPassword;
use App\Http\Responses\ResetLinkResponse;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;

class FortifyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);
        Fortify::updateUserPasswordsUsing(UpdateUserPassword::class);
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);

        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, ResetLinkResponse::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, ResetLinkResponse::class);

        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()->where('email', mb_strtolower(trim((string) $request->input('email'))))->first();

            if ($user === null || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }
            if (! $user->is_active) {
                throw ValidationException::withMessages(['email' => 'This account has been switched off. Ask your agency owner to turn it on again.']);
            }

            return $user;
        });

        Fortify::loginView(fn () => Inertia::render('auth/Login', ['status' => session('status')]));
        Fortify::registerView(fn (Request $request) => Inertia::render('auth/Register', [
            'plans' => Plan::query()->where('is_public', true)->orderBy('sort')->get(['code', 'name', 'price_monthly', 'tagline']),
            'plan' => $request->query('plan', 'growth'),
            'trialDays' => config('travelsetu.trial_days'),
            'legal' => config('travelsetu.legal'),
        ]));
        Fortify::requestPasswordResetLinkView(fn () => Inertia::render('auth/ForgotPassword', ['status' => session('status')]));
        Fortify::resetPasswordView(fn (Request $request) => Inertia::render('auth/ResetPassword', ['token' => $request->route('token'), 'email' => $request->query('email')]));
        Fortify::twoFactorChallengeView(fn () => Inertia::render('auth/TwoFactorChallenge'));
        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', ['status' => session('status'), 'email' => $request->user()->email]));

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(app(LoginRateLimiter::class)->throttleKeyFor($request)));
        RateLimiter::for('two-factor', fn (Request $request) => Limit::perMinute(5)->by($request->session()->get('login.id')));
    }
}
