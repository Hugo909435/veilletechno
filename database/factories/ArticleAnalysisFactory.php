<?php

namespace Database\Factories;

use App\Models\Article;
use App\Models\ArticleAnalysis;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArticleAnalysis>
 */
class ArticleAnalysisFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $signalTypes = [
            'opportunité',
            'menace',
            'tendance',
            'outil',
            'réglementation',
            'sécurité',
            'mise à jour produit',
        ];

        $impactLevels = ['faible', 'moyen', 'fort'];

        $actions = ['à lire', 'à surveiller', 'à tester', 'à appliquer vite', 'à anticiper'];

        return [
            'article_id' => Article::factory(),
            'ai_summary' => fake()->optional()->paragraph(),
            'fallback_summary' => fake()->optional()->paragraph(),
            'category' => fake()->optional()->randomElement([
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
            'signal_type' => fake()->optional()->randomElement($signalTypes),
            'impact_level' => fake()->optional()->randomElement($impactLevels),
            'impact_score' => fake()->numberBetween(0, 100),
            'global_score' => fake()->numberBetween(0, 100),
            'audience' => fake()->optional()->randomElements(
                ['startup', 'agence', 'SaaS', 'développeur', 'freelance', 'e-commerce'],
                fake()->numberBetween(1, 3)
            ),
            'recommended_action' => fake()->optional()->randomElement($actions),
            'why_it_matters' => fake()->optional()->paragraph(),
            'confidence_score' => fake()->optional()->numberBetween(40, 100),
            'analysis_source' => fake()->randomElement(['ai', 'fallback', 'hybrid']),
            'ai_error' => fake()->optional()->sentence(),
            'analyzed_at' => fake()->optional()->dateTimeBetween('-3 days', 'now'),
        ];
    }
}
