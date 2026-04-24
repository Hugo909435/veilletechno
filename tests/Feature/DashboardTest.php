<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\ArticleAnalysis;
use App\Models\Source;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_page_renders_inertia_sections(): void
    {
        $source = Source::factory()->create([
            'name' => 'Business Source',
            'is_active' => true,
        ]);

        $topArticle = Article::factory()->create([
            'source_id' => $source->id,
            'title' => 'Top impact article',
            'published_at' => now()->subHours(2),
        ]);

        ArticleAnalysis::factory()->create([
            'article_id' => $topArticle->id,
            'impact_level' => 'fort',
            'impact_score' => 95,
            'global_score' => 91,
            'category' => 'IA',
            'signal_type' => 'opportunité',
            'recommended_action' => 'à appliquer vite',
            'audience' => ['startup', 'SaaS'],
            'analysis_source' => 'fallback',
        ]);

        $this->get('/dashboard')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('topImpacts')
                ->has('trending')
                ->has('feed.data')
                ->has('feed.meta.links')
                ->has('filters')
                ->has('filterOptions')
                ->where('topImpacts.0.title', 'Top impact article')
                ->where('topImpacts.0.analysis_source', 'fallback')
            );
    }

    public function test_dashboard_applies_filters_from_query_string(): void
    {
        $sourceA = Source::factory()->create(['name' => 'Source A']);
        $sourceB = Source::factory()->create(['name' => 'Source B']);

        $matching = Article::factory()->create([
            'source_id' => $sourceA->id,
            'title' => 'OpenAI launch for SaaS teams',
            'published_at' => now()->subDays(2),
        ]);

        ArticleAnalysis::factory()->create([
            'article_id' => $matching->id,
            'ai_summary' => 'OpenAI annonce une mise à jour importante.',
            'category' => 'IA',
            'signal_type' => 'tendance',
            'impact_level' => 'fort',
            'impact_score' => 90,
            'audience' => ['SaaS', 'startup'],
            'recommended_action' => 'à lire',
        ]);

        $other = Article::factory()->create([
            'source_id' => $sourceB->id,
            'title' => 'Retail logistics overview',
            'published_at' => now()->subDays(2),
        ]);

        ArticleAnalysis::factory()->create([
            'article_id' => $other->id,
            'ai_summary' => 'Sujet ecommerce moins prioritaire.',
            'category' => 'E-commerce',
            'signal_type' => 'outil',
            'impact_level' => 'moyen',
            'impact_score' => 50,
            'audience' => ['agence'],
            'recommended_action' => 'à surveiller',
        ]);

        $query = http_build_query([
            'q' => 'OpenAI',
            'category' => 'IA',
            'signal_type' => 'tendance',
            'impact_level' => 'fort',
            'audience' => 'SaaS',
            'recommended_action' => 'à lire',
            'source' => $sourceA->id,
            'period' => '7d',
        ], '', '&', PHP_QUERY_RFC3986);

        $this->get('/dashboard?'.$query)
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('filters.q', 'OpenAI')
                ->where('filters.category', 'IA')
                ->where('filters.signal_type', 'tendance')
                ->where('filters.impact_level', 'fort')
                ->where('filters.audience', 'SaaS')
                ->where('filters.recommended_action', 'à lire')
                ->where('filters.source', (string) $sourceA->id)
                ->where('filters.period', '7d')
                ->has('feed.data', 1)
                ->where('feed.data.0.title', 'OpenAI launch for SaaS teams')
            );
    }

    public function test_it_toggles_saved_article_for_authenticated_user(): void
    {
        $user = User::factory()->create();
        $source = Source::factory()->create();
        $article = Article::factory()->create(['source_id' => $source->id]);

        $this->actingAs($user);

        $this->post(route('articles.save', $article))
            ->assertRedirect();

        $this->assertDatabaseHas('saved_articles', [
            'user_id' => $user->id,
            'article_id' => $article->id,
        ]);

        $this->post(route('articles.save', $article))
            ->assertRedirect();

        $this->assertDatabaseMissing('saved_articles', [
            'user_id' => $user->id,
            'article_id' => $article->id,
        ]);
    }

    public function test_articles_are_displayable_even_without_analysis(): void
    {
        $source = Source::factory()->create(['name' => 'No Analysis Source']);
        $article = Article::factory()->create([
            'source_id' => $source->id,
            'title' => 'Article without analysis',
            'published_at' => now()->subHours(1),
        ]);

        $this->get('/dashboard')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('feed.data', 1)
                ->where('feed.data.0.id', $article->id)
                ->where('feed.data.0.analysis_source', 'fallback')
            );
    }
}
