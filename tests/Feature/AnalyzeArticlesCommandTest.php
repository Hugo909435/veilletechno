<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleAnalysis;
use App\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnalyzeArticlesCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_uses_fallback_when_ai_is_disabled(): void
    {
        config()->set('services.ai.enabled', false);
        config()->set('services.openai.api_key', 'test-key');

        $article = $this->makeArticle('Google launches new AI feature for SEO');

        Http::fake();

        $this->artisan('radar:analyze-articles --limit=20')
            ->assertExitCode(0);

        Http::assertNothingSent();

        $this->assertDatabaseHas('article_analysis', [
            'article_id' => $article->id,
            'analysis_source' => 'fallback',
        ]);

        $analysis = ArticleAnalysis::query()->where('article_id', $article->id)->first();
        $this->assertNotNull($analysis);
        $this->assertNotEmpty($analysis->fallback_summary);
    }

    public function test_it_uses_fallback_when_openai_key_is_missing(): void
    {
        config()->set('services.ai.enabled', true);
        config()->set('services.ai.provider', 'openai');
        config()->set('services.openai.api_key', '');

        $article = $this->makeArticle('Stripe updates checkout flow for SaaS billing');

        Http::fake();

        $this->artisan('radar:analyze-articles --limit=20')
            ->assertExitCode(0);

        Http::assertNothingSent();

        $this->assertDatabaseHas('article_analysis', [
            'article_id' => $article->id,
            'analysis_source' => 'fallback',
        ]);
    }

    public function test_it_falls_back_when_openai_returns_error(): void
    {
        config()->set('services.ai.enabled', true);
        config()->set('services.ai.provider', 'openai');
        config()->set('services.ai.min_rule_score', 1);
        config()->set('services.openai.api_key', 'test-key');
        config()->set('services.openai.base_url', 'https://api.openai.com/v1');

        $article = $this->makeArticle('OpenAI and Google announce major AI shift');

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Rate limit exceeded'],
            ], 429),
        ]);

        $this->artisan('radar:analyze-articles --limit=20 --only-ai')
            ->assertExitCode(0);

        $analysis = ArticleAnalysis::query()->where('article_id', $article->id)->first();

        $this->assertNotNull($analysis);
        $this->assertSame('fallback', $analysis->analysis_source);
        $this->assertNotNull($analysis->ai_error);
        $this->assertStringContainsString('429', (string) $analysis->ai_error);
    }

    public function test_it_does_not_reanalyze_existing_article_without_force(): void
    {
        config()->set('services.ai.enabled', true);
        config()->set('services.openai.api_key', 'test-key');

        $source = Source::factory()->create();
        $article = Article::factory()->create([
            'source_id' => $source->id,
            'title' => 'Already analyzed article',
            'published_at' => now()->subHour(),
        ]);

        $analysis = ArticleAnalysis::factory()->create([
            'article_id' => $article->id,
            'analysis_source' => 'ai',
            'ai_summary' => 'Résumé existant',
            'fallback_summary' => 'Résumé fallback existant',
            'global_score' => 80,
        ]);

        $previousUpdatedAt = $analysis->updated_at;

        Http::fake();

        $this->artisan('radar:analyze-articles --limit=20')
            ->assertExitCode(0);

        Http::assertNothingSent();

        $analysis->refresh();

        $this->assertSame('Résumé existant', $analysis->ai_summary);
        $this->assertSame($previousUpdatedAt?->toDateTimeString(), $analysis->updated_at?->toDateTimeString());
    }

    public function test_it_skips_run_when_lock_is_already_held(): void
    {
        config()->set('services.openai.api_key', 'test-key');
        config()->set('services.openai.base_url', 'https://api.openai.com/v1');

        $lock = Cache::lock('radar:analyze-articles:lock', 120);
        $this->assertTrue($lock->get());

        try {
            Http::fake();
            $this->artisan('radar:analyze-articles --limit=20')
                ->assertExitCode(0);

            Http::assertNothingSent();
        } finally {
            $lock->release();
        }
    }

    public function test_only_fallback_option_avoids_openai_calls(): void
    {
        config()->set('services.ai.enabled', true);
        config()->set('services.openai.api_key', 'test-key');
        $article = $this->makeArticle('AWS outage impacts cloud workloads');

        Http::fake();

        $this->artisan('radar:analyze-articles --only-fallback --limit=20')
            ->assertExitCode(0);

        Http::assertNothingSent();
        $this->assertDatabaseHas('article_analysis', [
            'article_id' => $article->id,
            'analysis_source' => 'fallback',
        ]);
    }

    public function test_only_ai_option_calls_openai_on_high_priority_article(): void
    {
        config()->set('services.ai.enabled', true);
        config()->set('services.ai.provider', 'openai');
        config()->set('services.openai.api_key', 'test-key');
        config()->set('services.openai.base_url', 'https://api.openai.com/v1');

        $article = $this->makeArticle('Google SEO update with AI overview impact');

        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response($this->openAiResponseJson([
                'ai_summary' => 'Résumé court en français. Impact business direct.',
                'category' => 'SEO / GEO / Search',
                'signal_type' => 'mise à jour produit',
                'impact_level' => 'fort',
                'impact_score' => 88,
                'audience' => ['SaaS', 'agence'],
                'recommended_action' => 'à surveiller',
                'why_it_matters' => 'La visibilité organique peut évoluer rapidement.',
                'confidence_score' => 84,
            ]), 200),
        ]);

        $this->artisan('radar:analyze-articles --only-ai --limit=20')
            ->assertExitCode(0);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.openai.com/v1/chat/completions');

        $this->assertDatabaseHas('article_analysis', [
            'article_id' => $article->id,
            'analysis_source' => 'ai',
            'category' => 'SEO / GEO / Search',
        ]);
    }

    private function makeArticle(string $title): Article
    {
        $source = Source::factory()->create([
            'name' => 'OpenAI News',
            'reliability_score' => 10,
            'category_hint' => 'IA',
        ]);

        return Article::factory()->create([
            'source_id' => $source->id,
            'title' => $title,
            'excerpt' => 'A concise summary with business impact.',
            'raw_content' => str_repeat('content ', 100),
            'published_at' => now()->subHour(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $analysis
     * @return array<string, mixed>
     */
    private function openAiResponseJson(array $analysis): array
    {
        return [
            'choices' => [
                [
                    'message' => [
                        'content' => json_encode($analysis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    ],
                ],
            ],
        ];
    }
}
