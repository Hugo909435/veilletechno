<?php

namespace Database\Factories;

use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Source>
 */
class SourceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $baseUrl = fake()->url();

        return [
            'name' => fake()->company(),
            'url' => $baseUrl,
            'feed_url' => rtrim($baseUrl, '/').'/feed',
            'type' => 'rss',
            'category_hint' => fake()->optional()->randomElement([
                'IA',
                'SEO / GEO / Search',
                'E-commerce',
                'SaaS / Startups',
                'Développement',
                'Cybersécurité',
                'Paiement / Fintech',
                'Marketing digital',
                'Réglementation',
                'Infrastructure / Cloud',
                'Outils / Productivité',
            ]),
            'reliability_score' => fake()->numberBetween(1, 10),
            'is_active' => fake()->boolean(85),
            'last_fetched_at' => null,
            'last_error' => null,
        ];
    }
}
