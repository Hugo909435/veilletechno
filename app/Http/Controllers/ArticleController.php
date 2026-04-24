<?php

namespace App\Http\Controllers;

use App\Models\Article;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ArticleController extends Controller
{
    public function show(Request $request, Article $article): Response
    {
        $article->load(['source:id,name,url', 'analysis']);
        $analysis = $article->analysis;

        $similarArticles = Article::query()
            ->select('articles.*')
            ->leftJoin('article_analysis as analysis', 'analysis.article_id', '=', 'articles.id')
            ->with(['source:id,name', 'analysis'])
            ->where('articles.id', '!=', $article->id)
            ->when($analysis?->category, function ($query, string $category): void {
                $query->where('analysis.category', $category);
            })
            ->when($analysis?->signal_type, function ($query, string $signalType): void {
                $query->where('analysis.signal_type', $signalType);
            })
            ->orderByRaw('COALESCE(analysis.global_score, 0) DESC')
            ->orderByRaw('COALESCE(articles.published_at, articles.fetched_at) DESC')
            ->limit(6)
            ->get();

        $savedLookup = $request->user()
            ? array_flip($request->user()->savedArticles()->pluck('article_id')->all())
            : [];

        return Inertia::render('ArticleDetail', [
            'article' => $this->transformArticle($article, $savedLookup),
            'similarArticles' => $this->transformArticles($similarArticles, $savedLookup),
        ]);
    }

    /**
     * @param  array<int, int>  $savedLookup
     * @return array<string, mixed>
     */
    private function transformArticle(Article $article, array $savedLookup): array
    {
        $analysis = $article->analysis;

        return [
            'id' => $article->id,
            'slug' => $article->slug,
            'title' => $article->title,
            'url' => $article->url,
            'source' => [
                'name' => $article->source?->name,
                'url' => $article->source?->url,
            ],
            'published_at' => optional($article->published_at)->toIso8601String(),
            'fetched_at' => optional($article->fetched_at)->toIso8601String(),
            'language' => $article->language,
            'ai_summary' => $analysis?->ai_summary,
            'fallback_summary' => $analysis?->fallback_summary,
            'analysis_source' => $analysis?->analysis_source ?? 'fallback',
            'category' => $analysis?->category,
            'signal_type' => $analysis?->signal_type,
            'impact_level' => $analysis?->impact_level,
            'impact_score' => $analysis?->impact_score,
            'global_score' => $analysis?->global_score ?? 0,
            'audience' => $analysis?->audience ?? [],
            'recommended_action' => $analysis?->recommended_action,
            'why_it_matters' => $analysis?->why_it_matters,
            'raw_excerpt' => $article->rawExcerpt(),
            'is_saved' => isset($savedLookup[$article->id]),
        ];
    }

    /**
     * @param  iterable<Article>  $articles
     * @param  array<int, int>  $savedLookup
     * @return array<int, array<string, mixed>>
     */
    private function transformArticles(iterable $articles, array $savedLookup): array
    {
        $result = [];

        foreach ($articles as $article) {
            $analysis = $article->analysis;

            $result[] = [
                'id' => $article->id,
                'slug' => $article->slug,
                'title' => $article->title,
                'url' => $article->url,
                'source' => $article->source?->name,
                'published_at' => optional($article->published_at)->toIso8601String(),
                'fetched_at' => optional($article->fetched_at)->toIso8601String(),
                'language' => $article->language,
                'category' => $analysis?->category,
                'signal_type' => $analysis?->signal_type,
                'impact_level' => $analysis?->impact_level,
                'impact_score' => $analysis?->impact_score,
                'global_score' => $analysis?->global_score ?? 0,
                'ai_summary' => $analysis?->ai_summary,
                'fallback_summary' => $analysis?->fallback_summary,
                'analysis_source' => $analysis?->analysis_source ?? 'fallback',
                'is_saved' => isset($savedLookup[$article->id]),
            ];
        }

        return $result;
    }
}
