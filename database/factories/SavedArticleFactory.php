<?php

namespace Database\Factories;

use App\Models\Article;
use App\Models\SavedArticle;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SavedArticle>
 */
class SavedArticleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'article_id' => Article::factory(),
            'note' => fake()->optional()->sentence(),
        ];
    }
}
