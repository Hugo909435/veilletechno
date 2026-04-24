<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleAnalysis;
use App\Models\Source;
use App\Services\ArticleTranslationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ArticleTranslationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_translated_payload_for_article(): void
    {
        $source = Source::factory()->create();
        $article = Article::factory()->create([
            'source_id' => $source->id,
            'title' => 'Titre original',
        ]);

        ArticleAnalysis::factory()->create([
            'article_id' => $article->id,
            'fallback_summary' => 'Résumé original',
            'analysis_source' => 'fallback',
        ]);

        $mock = Mockery::mock(ArticleTranslationService::class);
        $mock->shouldReceive('translateArticle')
            ->once()
            ->withArgs(fn (Article $a, string $locale): bool => $a->id === $article->id && $locale === 'en')
            ->andReturn([
                'locale' => 'en',
                'title' => 'Original title',
                'summary' => 'Original summary',
                'translated' => true,
            ]);

        $this->app->instance(ArticleTranslationService::class, $mock);

        $this->getJson("/articles/{$article->id}/translation?target_locale=en")
            ->assertOk()
            ->assertJson([
                'locale' => 'en',
                'title' => 'Original title',
                'summary' => 'Original summary',
                'translated' => true,
            ]);
    }

    public function test_it_validates_target_locale(): void
    {
        $article = Article::factory()->create();

        $this->getJson("/articles/{$article->id}/translation?target_locale=es")
            ->assertStatus(422);
    }
}

