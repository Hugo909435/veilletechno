<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleAnalysis;
use App\Models\Source;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ArticleDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_article_detail_page_uses_slug_and_exposes_expected_content(): void
    {
        $source = Source::factory()->create([
            'name' => 'Main Source',
            'url' => 'https://example.com',
        ]);

        $article = Article::factory()->create([
            'source_id' => $source->id,
            'title' => 'Main strategic article',
            'slug' => 'main-strategic-article',
            'url' => 'https://example.com/main-strategic-article',
            'raw_content' => str_repeat('Raw content sentence. ', 150),
            'published_at' => now()->subHours(3),
        ]);

        ArticleAnalysis::factory()->create([
            'article_id' => $article->id,
            'category' => 'IA',
            'signal_type' => 'tendance',
            'impact_level' => 'fort',
            'impact_score' => 91,
            'global_score' => 95,
            'audience' => ['SaaS', 'startup'],
            'recommended_action' => 'à appliquer vite',
            'why_it_matters' => 'Acceleration des usages en entreprise.',
            'fallback_summary' => 'Résumé fallback',
            'analysis_source' => 'fallback',
        ]);

        $similar = Article::factory()->create([
            'source_id' => $source->id,
            'title' => 'Similar signal article',
            'slug' => 'similar-signal-article',
            'published_at' => now()->subHours(5),
        ]);

        ArticleAnalysis::factory()->create([
            'article_id' => $similar->id,
            'category' => 'IA',
            'signal_type' => 'tendance',
            'impact_level' => 'moyen',
            'impact_score' => 67,
            'global_score' => 69,
            'audience' => ['agence'],
        ]);

        $notSimilar = Article::factory()->create([
            'source_id' => $source->id,
            'title' => 'Different signal article',
            'slug' => 'different-signal-article',
        ]);

        ArticleAnalysis::factory()->create([
            'article_id' => $notSimilar->id,
            'category' => 'E-commerce',
            'signal_type' => 'outil',
            'impact_level' => 'faible',
            'impact_score' => 30,
        ]);

        $this->get('/articles/main-strategic-article')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ArticleDetail')
                ->where('article.slug', 'main-strategic-article')
                ->where('article.title', 'Main strategic article')
                ->where('article.category', 'IA')
                ->where('article.signal_type', 'tendance')
                ->where('article.recommended_action', 'à appliquer vite')
                ->where('article.source.name', 'Main Source')
                ->where('article.analysis_source', 'fallback')
                ->has('article.raw_excerpt')
                ->has('similarArticles', 1)
                ->where('similarArticles.0.slug', 'similar-signal-article')
            );
    }

    public function test_article_raw_excerpt_is_sanitized_before_rendering(): void
    {
        $source = Source::factory()->create(['name' => 'Main Source']);
        $article = Article::factory()->create([
            'source_id' => $source->id,
            'title' => 'Security focused article',
            'slug' => 'security-focused-article',
            'url' => 'https://example.com/security-focused-article',
            'raw_content' => "<p>Safe text</p><script>alert('xss')</script><img src='x' onerror='alert(1)'>",
        ]);

        $this->get('/articles/security-focused-article')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('ArticleDetail')
                ->where('article.raw_excerpt', function ($value): bool {
                    if (! is_string($value)) {
                        return false;
                    }

                    return str_contains($value, 'Safe text')
                        && ! str_contains($value, '<script')
                        && ! str_contains($value, '<img')
                        && ! str_contains($value, 'onerror');
                })
            );
    }
}
