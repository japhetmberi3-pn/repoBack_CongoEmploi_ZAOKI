<?php

namespace Database\Factories;

use App\Models\City;
use App\Models\Company;
use App\Models\Sector;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Company>
 */
class CompanyFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'legal_name' => $name.' SARL',
            'public_name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'sector_id' => Sector::inRandomOrder()->value('id'),
            'description' => fake()->paragraph(3),
            'address' => fake()->streetAddress(),
            'city_id' => City::where('is_active', true)->inRandomOrder()->value('id'),
            'email' => fake()->companyEmail(),
            'phone' => '+242 05 '.fake()->numerify('### ## ##'),
            'website' => fake()->url(),
            'verification_status' => 'unverified',
        ];
    }

    public function verified(): static
    {
        return $this->state(['verification_status' => 'verified', 'verified_at' => now()]);
    }

    /** Rattache un recruteur (propriétaire par défaut). */
    public function withMember(User $user, string $role = 'owner'): static
    {
        return $this->afterCreating(fn (Company $company) => $company->members()->attach($user->id, ['role' => $role, 'status' => 'active']));
    }
}
