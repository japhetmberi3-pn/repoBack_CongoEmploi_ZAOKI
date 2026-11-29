<?php

namespace Database\Factories;

use App\Enums\AccountType;
use App\Models\CandidateProfile;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'account_type' => AccountType::Candidate,
            'status' => 'active',
            'terms_accepted_at' => now(),
            'terms_version' => '1.0',
            'privacy_accepted_at' => now(),
            'privacy_version' => '1.0',
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn () => ['email_verified_at' => null]);
    }

    public function candidate(array $profile = []): static
    {
        return $this->state(['account_type' => AccountType::Candidate])
            ->afterCreating(function (User $user) use ($profile) {
                $user->assignRole(Role::CANDIDATE);
                CandidateProfile::factory()->for($user)->create($profile);
            });
    }

    public function recruiter(): static
    {
        return $this->state(['account_type' => AccountType::Recruiter])
            ->afterCreating(fn (User $user) => $user->assignRole(Role::RECRUITER));
    }

    public function moderator(): static
    {
        return $this->state(['account_type' => AccountType::Staff])
            ->afterCreating(fn (User $user) => $user->assignRole(Role::MODERATOR));
    }

    public function admin(): static
    {
        return $this->state(['account_type' => AccountType::Staff])
            ->afterCreating(fn (User $user) => $user->assignRole(Role::ADMIN));
    }
}
