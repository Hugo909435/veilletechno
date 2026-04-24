<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Source;
use App\Support\ArticleTaxonomy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    private const PERIODS = [
        ['value' => 'today', 'label' => "Aujourd'hui"],
        ['value' => '7d', 'label' => '7 derniers jours'],
        ['value' => '30d', 'label' => '30 derniers jours'],
    ];

    public function __invoke(Request $request): Response
    {
        $filters = $this->resolveFilters($request);
        $sourcesOptions = $this->resolveSourceOptions();

        if (
            ! Schema::hasTable('articles') ||
            ! Schema::hasTable('sources') ||
            ! Schema::hasTable('article_analysis')
        ) {
            return Inertia::render('Dashboard', [
                'topImpacts' => [],
                'trending' => [],
                'feed' => [
                    'data' => [],
                    'meta' => [
                        'current_page' => 1,
                        'last_page' => 1,
                        'per_page' => 12,
                        'total' => 0,
                        'links' => [],
                    ],
                ],
                'filters' => $filters,
                'filterOptions' => $this->filterOptions($sourcesOptions),
            ]);
        }

        $topImpacts = Article::query()
            ->select('articles.*')
            ->leftJoin('article_analysis as analysis', 'analysis.article_id', '=', 'articles.id')
            ->with(['source:id,name', 'analysis'])
            ->applyDashboardFilters($filters)
            ->where('analysis.impact_level', 'fort')
            ->orderByRaw('COALESCE(analysis.global_score, 0) DESC')
            ->orderByRaw('COALESCE(articles.published_at, articles.fetched_at) DESC')
            ->limit(10)
            ->get();

        $trending = Article::query()
            ->select('articles.*')
            ->leftJoin('article_analysis as analysis', 'analysis.article_id', '=', 'articles.id')
            ->with(['source:id,name', 'analysis'])
            ->applyDashboardFilters($filters)
            ->where(function ($query): void {
                $query->where('articles.published_at', '>=', now()->subHours(72))
                    ->orWhere(function ($fallback): void {
                        $fallback->whereNull('articles.published_at')
                            ->where('articles.fetched_at', '>=', now()->subHours(72));
                    });
            })
            ->orderByRaw('COALESCE(analysis.global_score, 0) DESC')
            ->orderByRaw('COALESCE(articles.published_at, articles.fetched_at) DESC')
            ->limit(12)
            ->get();

        $feed = Article::query()
            ->select('articles.*')
            ->leftJoin('article_analysis as analysis', 'analysis.article_id', '=', 'articles.id')
            ->with(['source:id,name', 'analysis'])
            ->applyDashboardFilters($filters)
            ->orderByRaw('COALESCE(analysis.global_score, 0) DESC')
            ->orderByRaw('COALESCE(articles.published_at, articles.fetched_at) DESC')
            ->paginate(12)
            ->withQueryString();

        $savedIds = $request->user()
            ? $request->user()->savedArticles()->pluck('article_id')->all()
            : [];

        return Inertia::render('Dashboard', [
            'topImpacts' => $this->transformArticles($topImpacts, $savedIds),
            'trending' => $this->transformArticles($trending, $savedIds),
            'feed' => [
                'data' => $this->transformArticles($feed->getCollection(), $savedIds),
                'meta' => [
                    'current_page' => $feed->currentPage(),
                    'last_page' => $feed->lastPage(),
                    'per_page' => $feed->perPage(),
                    'total' => $feed->total(),
                    'links' => $feed->linkCollection()->toArray(),
                ],
            ],
            'filters' => $filters,
            'filterOptions' => $this->filterOptions($sourcesOptions),
        ]);
    }

    /**
     * @param  iterable<Article>  $articles
     * @param  array<int, int>  $savedIds
     * @return array<int, array<string, mixed>>
     */
    private function transformArticles(iterable $articles, array $savedIds): array
    {
        $savedLookup = array_flip($savedIds);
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
                'why_it_matters' => $analysis?->why_it_matters,
                'audience' => $analysis?->audience ?? [],
                'recommended_action' => $analysis?->recommended_action,
                'is_saved' => isset($savedLookup[$article->id]),
            ];
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveFilters(Request $request): array
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', Rule::in(ArticleTaxonomy::CATEGORIES)],
            'signal_type' => ['nullable', 'string', Rule::in(ArticleTaxonomy::SIGNAL_TYPES)],
            'impact_level' => ['nullable', 'string', Rule::in(ArticleTaxonomy::IMPACT_LEVELS)],
            'audience' => ['nullable', 'string', Rule::in(ArticleTaxonomy::AUDIENCES)],
            'recommended_action' => ['nullable', 'string', Rule::in(ArticleTaxonomy::RECOMMENDED_ACTIONS)],
            'source' => ['nullable', 'integer'],
            'period' => ['nullable', 'string', Rule::in(array_column(self::PERIODS, 'value'))],
        ]);

        return [
            'q' => $this->nullableString($validated['q'] ?? null),
            'category' => $this->nullableString($validated['category'] ?? null),
            'signal_type' => $this->nullableString($validated['signal_type'] ?? null),
            'impact_level' => $this->nullableString($validated['impact_level'] ?? null),
            'audience' => $this->nullableString($validated['audience'] ?? null),
            'recommended_action' => $this->nullableString($validated['recommended_action'] ?? null),
            'source' => isset($validated['source']) ? (string) $validated['source'] : null,
            'period' => $this->nullableString($validated['period'] ?? null),
        ];
    }

    /**
     * @param  array<int, array{value:string,label:string}>  $sources
     * @return array<string, mixed>
     */
    private function filterOptions(array $sources): array
    {
        return [
            'categories' => ArticleTaxonomy::CATEGORIES,
            'signal_types' => ArticleTaxonomy::SIGNAL_TYPES,
            'impact_levels' => ArticleTaxonomy::IMPACT_LEVELS,
            'audiences' => ArticleTaxonomy::AUDIENCES,
            'recommended_actions' => ArticleTaxonomy::RECOMMENDED_ACTIONS,
            'periods' => self::PERIODS,
            'sources' => $sources,
        ];
    }

    /**
     * @return array<int, array{value:string,label:string}>
     */
    private function resolveSourceOptions(): array
    {
        if (! Schema::hasTable('sources')) {
            return [];
        }

        return Source::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Source $source): array => [
                'value' => (string) $source->id,
                'label' => $source->name,
            ])
            ->all();
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        return $trimmed === '' ? null : $trimmed;
    }
}
