<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\JobOffer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobOffer>
 */
class JobOfferFactory extends Factory
{
    public function definition(): array
    {
        $type = fake()->randomElement(['job', 'internship', 'first_job', 'apprenticeship', 'mission']);

        return [
            'company_id' => Company::factory(),
            'title' => fake()->jobTitle(),
            'summary' => fake()->sentence(15),
            'description' => fake()->paragraphs(4, true),
            'type' => $type,
            'contract_type' => match ($type) {
                'internship' => 'internship',
                'apprenticeship' => 'apprenticeship',
                'mission' => 'freelance',
                default => fake()->randomElement(['cdi', 'cdd']),
            },
            'city_id' => fn (array $a) => Company::find($a['company_id'])?->city_id,
            'sector_id' => fn (array $a) => Company::find($a['company_id'])?->sector_id,
            'education_level' => fake()->randomElement(['bac', 'bac_2', 'licence', 'master']),
            'min_experience_years' => fake()->numberBetween(0, 5),
            'salary_min' => fake()->optional()->numberBetween(100, 400) * 1000 ?: null,
            'salary_currency' => 'XAF',
            'salary_period' => 'month',
            'positions' => fake()->numberBetween(1, 3),
            'status' => 'draft',
        ];
    }

    public function published(): static
    {
        return $this->state(fn () => [
            'status' => 'published',
            'published_at' => now()->subDays(fake()->numberBetween(0, 20)),
            'expires_at' => now()->addDays(fake()->numberBetween(5, 40)),
        ]);
    }

    public function pending(): static
    {
        return $this->state(['status' => 'pending', 'submitted_at' => now()]);
    }
}
