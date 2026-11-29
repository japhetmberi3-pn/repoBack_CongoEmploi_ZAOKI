<?php

namespace Database\Factories;

use App\Models\CandidateProfile;
use App\Models\City;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CandidateProfile>
 */
class CandidateProfileFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'headline' => fake()->jobTitle(),
            'bio' => fake()->paragraph(),
            'phone' => '+242 06 '.fake()->numerify('### ## ##'),
            'city_id' => City::where('is_active', true)->inRandomOrder()->value('id'),
            'availability' => fake()->randomElement(['immediate', 'within_1_month', 'within_3_months']),
            'education_level' => fake()->randomElement(['bac', 'bac_2', 'licence', 'master']),
            'years_of_experience' => fake()->numberBetween(0, 10),
            'visibility' => 'private',
            'contact_consent' => false,
        ];
    }
}
