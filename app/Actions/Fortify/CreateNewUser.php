<?php

namespace App\Actions\Fortify;

use App\Models\Plan;
use App\Models\User;
use App\Services\Agencies\AgencyProvisioner;
use App\Support\Zone;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * Sign-up. The person who registers becomes the owner of a new agency.
 */
class CreateNewUser implements CreatesNewUsers
{
    public function __construct(private readonly AgencyProvisioner $provisioner) {}

    public function create(array $input): User
    {
        $data = Validator::make($input, [
            'agency_name' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'string', Password::default(), 'confirmed'],
            'plan' => ['nullable', Rule::exists(Plan::class, 'code')->where('is_public', true)],
            'timezone' => ['nullable', 'string'],
            'terms' => ['accepted'],
        ], ['terms.accepted' => 'Please accept the terms to create your account.'])->validate();

        return $this->provisioner->create(
            owner: ['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'phone' => $data['phone'] ?? null],
            business: ['name' => $data['agency_name'], 'plan' => $data['plan'] ?? 'growth', 'timezone' => Zone::name($data['timezone'] ?? null)],
        );
    }
}
