<?php

namespace Tests\Unit;

use App\Models\Article;
use App\Models\ArticleAnalysis;
use App\Models\Source;
use App\Services\ArticleScoringService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ArticleScoringServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_computes_and_clamps_score_to_100(): void
    {
        $source = Source::factory()->create(['reliability_score' => 10]);
        $article = Article::factory()->create([
            'source_id' => $source->id,
            'title' => 'Google AI launch for SaaS founders',
            'published_at' => now(),
            'reddit_score' => 250,
            'reddit_comments' => 80,
        ]);

        ArticleAnalysis::factory()->create([
            'article_id' => $article->id,
            'impact_level' => 'fort',
            'signal_type' => 'opportunité',
            'confidence_score' => 90,
            'global_score' => 0,
        ]);

        $service = app(ArticleScoringService::class);
        $score = $service->computeScore($article->fresh(['source', 'analysis']));

        $this->assertSame(100, $score);
    }

    public function test_score_is_always_between_zero_and_hundred(): void
    {
        $source = Source::factory()->create(['reliability_score' => 1]);
        $article = Article::factory()->create([
            'source_id' => $source->id,
            'title' => 'Low signal update',
            'published_at' => now()->subDays(10),
            'reddit_score' => 0,
            'reddit_comments' => 0,
        ]);

        ArticleAnalysis::factory()->create([
            'article_id' => $article->id,
            'impact_level' => 'faible',
            'signal_type' => 'outil',
            'confidence_score' => 40,
            'global_score' => 0,
        ]);

        $service = app(ArticleScoringService::class);
        $score = $service->computeScore($article->fresh(['source', 'analysis']));

        $this->assertGreaterThanOrEqual(0, $score);
        $this->assertLessThanOrEqual(100, $score);
    }

    public function test_compute_and_store_respects_force_flag(): void
    {
        $source = Source::factory()->create(['reliability_score' => 10]);
        $article = Article::factory()->create([
            'source_id' => $source->id,
            'title' => 'Stripe announces major AI tooling',
            'published_at' => now(),
            'reddit_score' => 300,
            'reddit_comments' => 100,
        ]);

        $analysis = ArticleAnalysis::factory()->create([
            'article_id' => $article->id,
            'impact_level' => 'fort',
            'signal_type' => 'opportunité',
            'confidence_score' => 82,
            'global_score' => 42,
        ]);

        $service = app(ArticleScoringService::class);

        $keptScore = $service->computeAndStore($article->fresh(['source', 'analysis']), false);
        $this->assertSame(42, $keptScore);
        $this->assertSame(42, (int) $analysis->fresh()->global_score);

        $recomputedScore = $service->computeAndStore($article->fresh(['source', 'analysis']), true);
        $this->assertSame(100, $recomputedScore);
        $this->assertSame(100, (int) $analysis->fresh()->global_score);
    }
}
