<?php

namespace Database\Factories;

use App\Models\Article;
use App\Models\Source;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $title = fake()->sentence(7);

        return [
            'source_id' => Source::factory(),
            'external_id' => fake()->optional()->uuid(),
            'title' => $title,
            'slug' => Str::slug($title).'-'.fake()->unique()->numerify('###'),
            'url' => fake()->unique()->url(),
            'excerpt' => fake()->optional()->paragraph(),
            'raw_content' => fake()->optional()->paragraphs(4, true),
            'published_at' => fake()->optional()->dateTimeBetween('-5 days', 'now'),
            'fetched_at' => fake()->dateTimeBetween('-1 day', 'now'),
            'language' => fake()->optional()->randomElement(['fr', 'en']),
            'image_url' => fake()->optional()->imageUrl(1280, 720, 'business'),
            'reddit_score' => fake()->optional()->numberBetween(0, 2000),
            'reddit_comments' => fake()->optional()->numberBetween(0, 500),
        ];
    }
}
