<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\ArticleAnalysis;
use App\Models\Source;
use App\Services\FeedFetcherService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AdminSourceController extends Controller
{
    public function index(): Response
    {
        $sources = Source::query()
            ->orderBy('name')
            ->get();

        $aiStatus = [
            'enabled' => (bool) config('services.ai.enabled', true),
            'provider' => (string) config('services.ai.provider', 'openai'),
            'openai_key_configured' => trim((string) config('services.openai.api_key', '')) !== '',
            'model' => (string) config('services.ai.model', 'gpt-4o-mini'),
            'ai_count' => ArticleAnalysis::query()->where('analysis_source', 'ai')->count(),
            'fallback_count' => ArticleAnalysis::query()->where('analysis_source', 'fallback')->count(),
            'hybrid_count' => ArticleAnalysis::query()->where('analysis_source', 'hybrid')->count(),
            'latest_errors' => ArticleAnalysis::query()
                ->whereNotNull('ai_error')
                ->where('ai_error', '!=', '')
                ->with('article:id,title,slug')
                ->orderByDesc('analyzed_at')
                ->orderByDesc('updated_at')
                ->limit(8)
                ->get()
                ->map(fn (ArticleAnalysis $analysis): array => [
                    'id' => $analysis->id,
                    'article_id' => $analysis->article_id,
                    'article_title' => $analysis->article?->title,
                    'article_slug' => $analysis->article?->slug,
                    'analysis_source' => $analysis->analysis_source,
                    'ai_error' => $analysis->ai_error,
                    'analyzed_at' => optional($analysis->analyzed_at)->toIso8601String(),
                ])
                ->values()
                ->all(),
        ];

        $articles = Article::query()
            ->with(['source:id,name', 'analysis'])
            ->whereHas('analysis')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (Article $article): array => [
                'id' => $article->id,
                'slug' => $article->slug,
                'title' => $article->title,
                'source' => $article->source?->name,
                'published_at' => optional($article->published_at)->toIso8601String(),
                'analysis_source' => $article->analysis?->analysis_source ?? 'fallback',
                'global_score' => $article->analysis?->global_score ?? 0,
                'impact_level' => $article->analysis?->impact_level,
                'category' => $article->analysis?->category,
                'signal_type' => $article->analysis?->signal_type,
                'ai_error' => $article->analysis?->ai_error,
                'analyzed_at' => optional($article->analysis?->analyzed_at)->toIso8601String(),
            ])
            ->values()
            ->all();

        return Inertia::render('AdminSources', [
            'sources' => $sources->map(fn (Source $source): array => [
                'id' => $source->id,
                'name' => $source->name,
                'url' => $source->url,
                'feed_url' => $source->feed_url,
                'type' => $source->type,
                'category_hint' => $source->category_hint,
                'reliability_score' => $source->reliability_score,
                'is_active' => $source->is_active,
                'last_fetched_at' => optional($source->last_fetched_at)->toIso8601String(),
                'last_error' => $source->last_error,
                'created_at' => optional($source->created_at)->toIso8601String(),
                'updated_at' => optional($source->updated_at)->toIso8601String(),
            ])->values()->all(),
            'aiStatus' => $aiStatus,
            'articles' => $articles,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateSource($request);
        Source::query()->create($validated);

        return back()->with('success', 'Source créée avec succès.');
    }

    public function update(Request $request, Source $source): RedirectResponse
    {
        $validated = $this->validateSource($request);
        $source->update($validated);

        return back()->with('success', 'Source mise à jour.');
    }

    public function toggle(Source $source): RedirectResponse
    {
        $source->update([
            'is_active' => ! $source->is_active,
        ]);

        return back()->with(
            'success',
            $source->is_active ? 'Source activée.' : 'Source désactivée.'
        );
    }

    public function destroy(Source $source): RedirectResponse
    {
        $source->delete();

        return back()->with('success', 'Source supprimée.');
    }

    public function test(Source $source, FeedFetcherService $feedFetcherService): RedirectResponse
    {
        try {
            $result = $feedFetcherService->testSource($source);
            $source->forceFill([
                'last_fetched_at' => now(),
                'last_error' => null,
            ])->save();

            return back()->with('success', sprintf(
                'Flux valide pour %s: %d item(s) détecté(s).',
                $source->name,
                $result['parsed']
            ));
        } catch (\Throwable $exception) {
            $source->forceFill([
                'last_fetched_at' => now(),
                'last_error' => Str::limit($exception->getMessage(), 5000),
            ])->save();

            return back()->with('error', sprintf(
                'Test flux échoué pour %s: %s',
                $source->name,
                $exception->getMessage()
            ));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateSource(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'url' => ['required', 'url', 'max:2048'],
            'feed_url' => ['required', 'url', 'max:2048'],
            'type' => ['required', 'in:rss'],
            'category_hint' => ['nullable', 'string', 'max:255'],
            'reliability_score' => ['required', 'integer', 'between:0,10'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);

        return $validated;
    }
}
